<?php

declare(strict_types=1);

/** Load WooCommerce credentials from a PHP file protected by config/.htaccess. */
function pim_wc_config(): array
{
    $file = dirname(__DIR__) . '/config/woocommerce.local.php';
    if (!is_file($file)) {
        return [];
    }
    $config = require $file;
    return is_array($config) ? $config : [];
}

function pim_wc_is_configured(?array $config = null): bool
{
    $config ??= pim_wc_config();
    return !empty($config['store_url']) && !empty($config['consumer_key']) && !empty($config['consumer_secret']);
}

/** Build the canonical URL used by WooCommerce's OAuth 1.0a HTTP authentication. */
function pim_wc_canonical_url(string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $url;
    }
    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);
    $port = isset($parts['port']) ? (int) $parts['port'] : null;
    $defaultPort = ($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443);
    $authority = $host . (($port !== null && !$defaultPort) ? ':' . $port : '');
    return $scheme . '://' . $authority . ($parts['path'] ?? '/');
}

/** Make an authenticated request to WooCommerce REST API v3. */
function pim_wc_request(string $method, string $endpoint, array $query = [], ?array $body = null, ?array $config = null): array
{
    $config ??= pim_wc_config();
    if (!pim_wc_is_configured($config)) {
        return ['success' => false, 'status' => 0, 'data' => null, 'message' => 'WooCommerce is not configured yet.'];
    }
    if (!function_exists('curl_init')) {
        return ['success' => false, 'status' => 0, 'data' => null, 'message' => 'PHP cURL is not enabled. Enable the cURL extension in XAMPP.'];
    }

    $base = rtrim((string) $config['store_url'], '/');
    // Use WordPress' query-based REST route. This works even when Apache's
    // rewrite rules for /wp-json/ are unavailable (common in local XAMPP setups).
    $url = $base . '/';
    $route = '/wc/v3/' . ltrim($endpoint, '/');
    $method = strtoupper($method);
    $parts = parse_url($url);
    $isHttps = isset($parts['scheme']) && strtolower((string) $parts['scheme']) === 'https';
    $queryParams = array_merge(['rest_route' => $route], $query);

    if ($isHttps) {
        // WooCommerce supports HTTP Basic authentication over HTTPS.
        $requestUrl = $url . '?' . http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);
    } else {
        // WooCommerce requires signed OAuth 1.0a requests over plain HTTP.
        // Include rest_route and all ordinary query parameters in the signature.
        $oauth = [
            'oauth_consumer_key' => (string) $config['consumer_key'],
            'oauth_nonce' => bin2hex(random_bytes(16)),
            'oauth_signature_method' => 'HMAC-SHA256',
            'oauth_timestamp' => (string) time(),
        ];
        $signatureParams = array_merge($queryParams, $oauth);
        $encoded = [];
        foreach ($signatureParams as $key => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $encoded[rawurlencode((string) $key)] = rawurlencode((string) $value);
        }
        ksort($encoded, SORT_STRING);
        $normalised = [];
        foreach ($encoded as $key => $value) {
            $normalised[] = $key . '=' . $value;
        }
        $parameterString = implode('&', $normalised);
        $baseRequestUri = pim_wc_canonical_url($base);
        $baseString = $method . '&' . rawurlencode($baseRequestUri) . '&' . rawurlencode($parameterString);
        $signingKey = (string) $config['consumer_secret'] . '&';
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha256', $baseString, $signingKey, true));
        $requestParams = array_merge($queryParams, $oauth);
        $requestUrl = $url . '?' . http_build_query($requestParams, '', '&', PHP_QUERY_RFC3986);
    }

    $curl = curl_init($requestUrl);
    $headers = ['Accept: application/json'];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 22,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($isHttps) {
        curl_setopt($curl, CURLOPT_USERPWD, (string) $config['consumer_key'] . ':' . (string) $config['consumer_secret']);
        curl_setopt($curl, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    }
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    }

    $raw = curl_exec($curl);
    $curlError = curl_error($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($raw === false) {
        return ['success' => false, 'status' => $status, 'data' => null, 'message' => 'Connection error: ' . ($curlError !== '' ? $curlError : 'Unable to contact the store.')];
    }
    $decoded = json_decode((string) $raw, true);
    $isJson = json_last_error() === JSON_ERROR_NONE;
    $success = $status >= 200 && $status < 300 && $isJson;
    $message = 'WooCommerce request completed.';
    if (!$success) {
        if (is_array($decoded) && isset($decoded['message'])) {
            $message = (string) $decoded['message'];
        } elseif ($status === 0) {
            $message = 'No HTTP response was received. Check Apache, the store URL and the WordPress REST API.';
        } elseif (!$isJson) {
            $message = 'WooCommerce returned a non-JSON response (HTTP ' . $status . '). Check the store URL and WordPress REST API.';
        } else {
            $message = 'WooCommerce returned HTTP ' . $status . '.';
        }
    }
    return ['success' => $success, 'status' => $status, 'data' => $decoded, 'message' => $message];
}

function pim_wc_products(string $search = ''): array
{
    $query = ['per_page' => 50, 'orderby' => 'date', 'order' => 'desc'];
    if ($search !== '') {
        $query['search'] = $search;
    }
    return pim_wc_request('GET', 'products', $query);
}

function pim_wc_find_or_create_category(string $name): ?int
{
    $name = trim($name);
    if ($name === '') {
        return null;
    }
    $found = pim_wc_request('GET', 'products/categories', ['search' => $name, 'per_page' => 100]);
    if (!$found['success'] || !is_array($found['data'])) {
        return null;
    }
    foreach ($found['data'] as $category) {
        if (strcasecmp((string) ($category['name'] ?? ''), $name) === 0) {
            return (int) $category['id'];
        }
    }
    $created = pim_wc_request('POST', 'products/categories', [], ['name' => $name]);
    return $created['success'] && isset($created['data']['id']) ? (int) $created['data']['id'] : null;
}

/** Parse `Color: Black, White | Size: S, M, L` into WooCommerce custom attributes. */
function pim_wc_parse_attributes(string $input): array
{
    $attributes = [];
    foreach (preg_split('/\s*\|\s*/', trim($input)) ?: [] as $pair) {
        if ($pair === '' || !str_contains($pair, ':')) {
            continue;
        }
        [$name, $values] = array_map('trim', explode(':', $pair, 2));
        $options = array_values(array_filter(array_map('trim', explode(',', $values)), static fn (string $value): bool => $value !== ''));
        if ($name !== '' && $options !== []) {
            $attributes[] = ['name' => $name, 'options' => $options, 'visible' => true, 'variation' => false];
        }
    }
    return $attributes;
}

function pim_wc_attribute_text(array $attributes): string
{
    $chunks = [];
    foreach ($attributes as $attribute) {
        $name = trim((string) ($attribute['name'] ?? ''));
        $options = $attribute['options'] ?? [];
        if ($name !== '' && is_array($options) && $options !== []) {
            $chunks[] = $name . ': ' . implode(', ', array_map('strval', $options));
        }
    }
    return implode(' | ', $chunks);
}
