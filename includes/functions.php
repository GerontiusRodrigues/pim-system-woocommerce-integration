<?php

declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function load_products(): array
{
    $file = DATA_FILE;
    if (!is_file($file)) {
        return [];
    }

    $contents = file_get_contents($file);
    if ($contents === false || trim($contents) === '') {
        return [];
    }

    $products = json_decode($contents, true);
    return is_array($products) ? $products : [];
}

function save_products(array $products): bool
{
    $directory = dirname(DATA_FILE);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        return false;
    }

    $json = json_encode(array_values($products), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }

    $temporaryFile = DATA_FILE . '.tmp';
    if (file_put_contents($temporaryFile, $json, LOCK_EX) === false) {
        return false;
    }

    return rename($temporaryFile, DATA_FILE);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(): bool
{
    $submitted = $_POST['csrf_token'] ?? '';
    return is_string($submitted)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submitted);
}

function redirect_to_dashboard(array $query = []): never
{
    $url = 'index.php';
    if ($query !== []) {
        $url .= '?' . http_build_query($query);
    }
    header('Location: ' . $url);
    exit;
}

function normalise_product_input(array $input): array
{
    return [
        'name' => trim((string) ($input['name'] ?? '')),
        'sku' => strtoupper(trim((string) ($input['sku'] ?? ''))),
        'category' => trim((string) ($input['category'] ?? '')),
        'price' => trim((string) ($input['price'] ?? '')),
        'stock' => trim((string) ($input['stock'] ?? '0')),
        'status' => (string) ($input['status'] ?? 'Draft'),
        'attributes' => trim((string) ($input['attributes'] ?? '')),
        'description' => trim((string) ($input['description'] ?? '')),
    ];
}

function validate_product(array $product, array $existingProducts, ?string $currentId = null): array
{
    $errors = [];

    if ($product['name'] === '') {
        $errors[] = 'Product name is required.';
    }
    if ($product['sku'] === '') {
        $errors[] = 'SKU is required.';
    } else {
        foreach ($existingProducts as $existing) {
            if (($existing['sku'] ?? '') === $product['sku'] && ($existing['id'] ?? '') !== $currentId) {
                $errors[] = 'That SKU is already being used by another product.';
                break;
            }
        }
    }
    if ($product['category'] === '') {
        $errors[] = 'Please select or enter a category.';
    }
    if ($product['price'] === '' || !is_numeric($product['price']) || (float) $product['price'] < 0) {
        $errors[] = 'Enter a valid price that is zero or greater.';
    }
    if ($product['stock'] === '' || filter_var($product['stock'], FILTER_VALIDATE_INT) === false || (int) $product['stock'] < 0) {
        $errors[] = 'Stock must be a whole number that is zero or greater.';
    }
    if (!in_array($product['status'], ['Active', 'Draft'], true)) {
        $errors[] = 'Select a valid product status.';
    }

    return $errors;
}

function format_price(float|int|string $price): string
{
    return '$' . number_format((float) $price, 2);
}

function product_initials(string $name): string
{
    $words = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach (array_slice($words, 0, 2) as $word) {
        if ($word !== '') {
            $initials .= function_exists('mb_substr') ? mb_substr($word, 0, 1) : substr($word, 0, 1);
        }
    }
    return strtoupper($initials !== '' ? $initials : 'PR');
}
