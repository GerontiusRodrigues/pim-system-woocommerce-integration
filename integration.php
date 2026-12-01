<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/woocommerce.php';

$config = pim_wc_config();
$connected = pim_wc_is_configured($config);
$pageError = '';
$pageSuccess = '';
$editProduct = null;
$mode = (string) ($_GET['mode'] ?? 'list');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        set_flash('error', 'Security token expired. Refresh the page and try again.');
        header('Location: integration.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_connection') {
        $storeUrl = rtrim(trim((string) ($_POST['store_url'] ?? '')), '/');
        $consumerKey = trim((string) ($_POST['consumer_key'] ?? ''));
        $consumerSecret = trim((string) ($_POST['consumer_secret'] ?? ''));
        $parts = parse_url($storeUrl);
        if (!filter_var($storeUrl, FILTER_VALIDATE_URL) || !is_array($parts) || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || empty($parts['host']) || isset($parts['query']) || isset($parts['fragment'])) {
            set_flash('error', 'Enter a valid store URL, such as http://localhost/wordpress. Do not include /wp-admin or the API path.');
            header('Location: integration.php?mode=settings'); exit;
        }
        if ($consumerKey === '' || $consumerSecret === '') {
            set_flash('error', 'Both the Consumer Key and Consumer Secret are required.');
            header('Location: integration.php?mode=settings'); exit;
        }
        $candidate = ['store_url' => $storeUrl, 'consumer_key' => $consumerKey, 'consumer_secret' => $consumerSecret];
        $test = pim_wc_request('GET', 'products', ['per_page' => 1], null, $candidate);
        if (!$test['success']) {
            set_flash('error', 'Connection test failed: ' . $test['message'] . ' (HTTP ' . $test['status'] . '). Check the store URL, API keys and Read/Write permission.');
            header('Location: integration.php?mode=settings'); exit;
        }
        $file = __DIR__ . '/config/woocommerce.local.php';
        $php = "<?php\n// Local WooCommerce credentials. Keep this file private and do not commit it.\nreturn " . var_export($candidate, true) . ";\n";
        if (file_put_contents($file, $php, LOCK_EX) === false) {
            set_flash('error', 'The connection worked, but the credentials file could not be saved. Check folder permissions for config/.');
            header('Location: integration.php?mode=settings'); exit;
        }
        set_flash('success', 'WooCommerce connected successfully. Your live products are ready to manage.');
        header('Location: integration.php'); exit;
    }

    if ($action === 'disconnect') {
        $file = __DIR__ . '/config/woocommerce.local.php';
        if (is_file($file)) { unlink($file); }
        set_flash('success', 'WooCommerce credentials removed from this PIM application.');
        header('Location: integration.php'); exit;
    }

    if ($action === 'save_product' && $connected) {
        $id = (int) ($_POST['product_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $sku = trim((string) ($_POST['sku'] ?? ''));
        $price = trim((string) ($_POST['regular_price'] ?? ''));
        $stock = trim((string) ($_POST['stock_quantity'] ?? '0'));
        $categoryName = trim((string) ($_POST['category'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'draft');
        $description = trim((string) ($_POST['description'] ?? ''));
        $attributeText = trim((string) ($_POST['attributes'] ?? ''));
        $errors = [];
        if ($name === '') $errors[] = 'Product name is required.';
        if ($price === '' || !is_numeric($price) || (float) $price < 0) $errors[] = 'Enter a valid price.';
        if ($stock === '' || filter_var($stock, FILTER_VALIDATE_INT) === false || (int) $stock < 0) $errors[] = 'Stock must be a whole number of zero or greater.';
        if (!in_array($status, ['publish', 'draft', 'pending', 'private'], true)) $errors[] = 'Choose a valid product status.';
        if ($errors !== []) {
            set_flash('error', implode(' ', $errors));
            header('Location: integration.php?mode=' . ($id > 0 ? 'edit&id=' . $id : 'new')); exit;
        }
        $payload = [
            'name' => $name,
            'type' => 'simple',
            'regular_price' => number_format((float) $price, 2, '.', ''),
            'description' => $description,
            'sku' => $sku,
            'manage_stock' => true,
            'stock_quantity' => (int) $stock,
            'status' => $status,
            'attributes' => pim_wc_parse_attributes($attributeText),
        ];
        if ($categoryName !== '') {
            $categoryId = pim_wc_find_or_create_category($categoryName);
            if ($categoryId === null) {
                set_flash('error', 'Could not find or create the category. Check your API key has Read/Write permissions.');
                header('Location: integration.php?mode=' . ($id > 0 ? 'edit&id=' . $id : 'new')); exit;
            }
            $payload['categories'] = [['id' => $categoryId]];
        }
        $result = $id > 0
            ? pim_wc_request('PUT', 'products/' . $id, [], $payload)
            : pim_wc_request('POST', 'products', [], $payload);
        if ($result['success']) {
            set_flash('success', $id > 0 ? 'Product updated in WooCommerce.' : 'Product created in WooCommerce.');
            header('Location: integration.php'); exit;
        }
        set_flash('error', 'WooCommerce could not save the product: ' . $result['message'] . ' (HTTP ' . $result['status'] . ').');
        header('Location: integration.php?mode=' . ($id > 0 ? 'edit&id=' . $id : 'new')); exit;
    }

    if ($action === 'delete_product' && $connected) {
        $id = (int) ($_POST['product_id'] ?? 0);
        if ($id > 0) {
            $result = pim_wc_request('DELETE', 'products/' . $id);
            if ($result['success']) set_flash('success', 'Product moved to the WooCommerce trash.');
            else set_flash('error', 'Could not delete product: ' . $result['message']);
        }
        header('Location: integration.php'); exit;
    }

    header('Location: integration.php'); exit;
}

$flash = get_flash();
$products = [];
$search = trim((string) ($_GET['q'] ?? ''));
if ($connected && $mode !== 'settings') {
    $response = pim_wc_products($search);
    if ($response['success'] && is_array($response['data'])) {
        $products = $response['data'];
    } else {
        $pageError = $response['message'] . ' (HTTP ' . $response['status'] . ').';
    }
}
if ($connected && $mode === 'edit') {
    $editId = (int) ($_GET['id'] ?? 0);
    foreach ($products as $product) {
        if ((int) ($product['id'] ?? 0) === $editId) { $editProduct = $product; break; }
    }
    if ($editProduct === null && $editId > 0) {
        $one = pim_wc_request('GET', 'products/' . $editId);
        if ($one['success']) $editProduct = $one['data'];
    }
}

$categoryValue = '';
$attributeValue = '';
if (is_array($editProduct)) {
    $categoryValue = (string) ($editProduct['categories'][0]['name'] ?? '');
    $attributeValue = pim_wc_attribute_text(is_array($editProduct['attributes'] ?? null) ? $editProduct['attributes'] : []);
}

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kilowott Hackathon · WooCommerce Integration</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/integration.css">
</head>
<body>
<div class="wc-shell">
    <header class="wc-topbar">
        <a class="wc-brand" href="integration.php"><span class="brand-symbol">P</span><span>PIM<span class="brand-light"> System</span></span></a>
        <span class="top-status"><i></i><?= $connected ? 'STORE CONNECTED' : 'NOT CONNECTED' ?></span>
    </header>
    <main class="wc-main">
        <div class="wc-heading-row">
            <div><p class="eyebrow">PRODUCT INFORMATION MANAGEMENT</p><h1>WooCommerce PIM</h1><p class="subheading">Manage product data directly in your WooCommerce store.</p></div>
            <?php if ($connected && $mode === 'list'): ?><a class="btn btn-primary" href="integration.php?mode=new">＋ Add product</a><?php endif; ?>
        </div>

        <?php if ($flash !== null): ?><div class="notice <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
        <?php if ($pageError !== ''): ?><div class="notice error"><?= e($pageError) ?></div><?php endif; ?>

        <?php if (!$connected || $mode === 'settings'): ?>
            <section class="connect-grid">
                <div class="connect-copy">
                    <div class="connect-icon">↔</div><h2>Connect your WooCommerce store</h2>
                    <p>Enter your store URL and REST API credentials. The credentials are saved in a private PHP configuration file on this computer and are never sent to the browser as page data.</p>
                    <div class="security-note"><strong>Local HTTP authentication</strong><span>This app uses WordPress' query-based REST route, so it also works when the <code>/wp-json/</code> rewrite URL is unavailable. For local HTTP stores it signs requests with OAuth 1.0a; for HTTPS stores it uses HTTP Basic authentication.</span></div>
                    <a class="text-link" href="https://woocommerce.github.io/woocommerce-rest-api-docs/" target="_blank" rel="noopener">WooCommerce REST API documentation ↗</a>
                </div>
                <form class="connect-form" method="post">
                    <h3>Connection details</h3>
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_connection">
                    <label>Store URL<input type="url" name="store_url" required value="<?= e((string) ($config['store_url'] ?? 'http://localhost/wordpress')) ?>" placeholder="http://localhost/wordpress"><small>Use the WordPress site root, without /wp-admin or /wp-json.</small></label>
                    <label>Consumer Key<input type="text" name="consumer_key" required autocomplete="off" placeholder="ck_…" value=""></label>
                    <label>Consumer Secret<input type="password" name="consumer_secret" required autocomplete="new-password" placeholder="cs_…"></label>
                    <button class="btn btn-primary btn-full" type="submit">Test connection &amp; save</button>
                    <p class="form-foot">Use an API key with <strong>Read/Write</strong> permissions. Secrets remain on your local XAMPP server.</p>
                </form>
            </section>
            <section class="steps-card"><h3>Before connecting</h3><ol><li>In WordPress, open <strong>WooCommerce → Settings → Advanced → REST API</strong>.</li><li>Click <strong>Add key</strong>, choose your admin user and set permission to <strong>Read/Write</strong>.</li><li>Generate the key, then enter the Consumer Key and Consumer Secret above.</li><li>The connector uses the query-based REST route (<code>?rest_route=</code>), so Apache pretty-permalink rewriting is not required.</li></ol></section>
        <?php elseif ($mode === 'new' || $mode === 'edit'): ?>
            <?php
                $p = is_array($editProduct) ? $editProduct : [];
                $statusValue = (string) ($p['status'] ?? 'draft');
                $priceValue = (string) ($p['regular_price'] ?? '');
                $stockValue = (string) ($p['stock_quantity'] ?? '0');
            ?>
            <section class="editor-card">
                <div class="editor-header"><div><p class="eyebrow">WOOCOMMERCE PRODUCT</p><h2><?= $mode === 'edit' ? 'Edit product' : 'Create product' ?></h2><p>Changes are saved directly to your WooCommerce store.</p></div><a class="btn btn-quiet" href="integration.php">← Back to catalogue</a></div>
                <?php if ($mode === 'edit' && $editProduct === null): ?><div class="notice error">The requested product could not be found. Return to the catalogue and try again.</div><?php else: ?>
                <form method="post" class="product-editor">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_product"><input type="hidden" name="product_id" value="<?= (int) ($p['id'] ?? 0) ?>">
                    <div class="editor-grid">
                        <label class="wide">Product name <b>*</b><input name="name" required maxlength="120" value="<?= e($p['name'] ?? '') ?>" placeholder="e.g. Everyday Cotton T-Shirt"></label>
                        <label>SKU<input name="sku" maxlength="80" value="<?= e($p['sku'] ?? '') ?>" placeholder="e.g. APP-TS-001"></label>
                        <label>Category<input name="category" value="<?= e($categoryValue) ?>" placeholder="e.g. Apparel"><small>Existing categories are reused; new names are created automatically.</small></label>
                        <label>Regular price <b>*</b><input type="number" min="0" step="0.01" name="regular_price" required value="<?= e($priceValue) ?>" placeholder="0.00"></label>
                        <label>Stock quantity <b>*</b><input type="number" min="0" step="1" name="stock_quantity" required value="<?= e($stockValue) ?>"></label>
                        <label>Status<select name="status"><option value="publish" <?= $statusValue === 'publish' ? 'selected' : '' ?>>Published</option><option value="draft" <?= $statusValue === 'draft' ? 'selected' : '' ?>>Draft</option><option value="pending" <?= $statusValue === 'pending' ? 'selected' : '' ?>>Pending review</option><option value="private" <?= $statusValue === 'private' ? 'selected' : '' ?>>Private</option></select></label>
                        <label class="wide">Product attributes<input name="attributes" maxlength="500" value="<?= e($attributeValue) ?>" placeholder="Colour: Black, White | Size: S, M, L"><small>Format: Attribute name: value 1, value 2 | Another attribute: value 1</small></label>
                        <label class="wide">Description<textarea name="description" rows="4" maxlength="5000" placeholder="Describe the product..."><?= e($p['description'] ?? '') ?></textarea></label>
                    </div>
                    <div class="editor-actions"><span><b>*</b> Required fields</span><button class="btn btn-primary" type="submit"><?= $mode === 'edit' ? 'Save changes to WooCommerce' : 'Create in WooCommerce' ?></button></div>
                </form><?php endif; ?>
            </section>
        <?php else: ?>
            <section class="metric-row"><article><span>Products loaded</span><strong><?= count($products) ?></strong></article><article><span>Published</span><strong><?= count(array_filter($products, static fn($p) => ($p['status'] ?? '') === 'publish')) ?></strong></article><article><span>Drafts</span><strong><?= count(array_filter($products, static fn($p) => ($p['status'] ?? '') === 'draft')) ?></strong></article><article><span>Data source</span><strong class="source-text">Live WooCommerce</strong></article></section>
            <section class="catalogue-card">
                <div class="catalogue-head"><div><h2>Product catalogue</h2><p>These records are fetched live from WooCommerce on page load.</p></div><form class="search-form" method="get"><input type="search" name="q" value="<?= e($search) ?>" placeholder="Search products..."><button class="btn btn-quiet" type="submit">Search</button></form></div>
                <div class="table-scroll"><table><thead><tr><th>PRODUCT</th><th>SKU</th><th>CATEGORY</th><th>PRICE</th><th>STOCK</th><th>STATUS</th><th>ACTIONS</th></tr></thead><tbody>
                    <?php if ($products === []): ?><tr><td colspan="7" class="empty-row">No products found. Add your first WooCommerce product.</td></tr><?php else: foreach ($products as $product):
                        $stockQty = $product['stock_quantity'] ?? null;
                        $categoryNames = implode(', ', array_map(static fn($c) => (string) ($c['name'] ?? ''), $product['categories'] ?? []));
                        $status = (string) ($product['status'] ?? 'draft');
                    ?><tr>
                        <td><strong><?= e($product['name'] ?? 'Untitled') ?></strong><small>WooCommerce ID #<?= (int) ($product['id'] ?? 0) ?></small></td>
                        <td><code><?= e($product['sku'] ?? '—') ?></code></td><td><?= e($categoryNames !== '' ? $categoryNames : 'Uncategorised') ?></td>
                        <td><?= e((string) ($product['price'] ?? $product['regular_price'] ?? '0.00')) ?></td>
                        <td><?= $stockQty === null ? 'Not managed' : (int) $stockQty ?></td>
                        <td><span class="status-pill <?= $status === 'publish' ? 'published' : 'unpublished' ?>"><?= e(ucfirst($status)) ?></span></td>
                        <td><div class="row-actions"><a class="btn btn-small btn-quiet" href="integration.php?mode=edit&amp;id=<?= (int) $product['id'] ?>">Edit</a><form method="post" onsubmit="return confirm('Move this product to the WooCommerce trash?');"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>"><button class="btn btn-small btn-danger-quiet" type="submit">Delete</button></form></div></td>
                    </tr><?php endforeach; endif; ?>
                </tbody></table></div>
                <div class="table-note">Showing up to 20 products from WooCommerce. Use search to find products beyond the first page.</div>
            </section>
        <?php endif; ?>
        <footer class="wc-footer"><span>PIM Studio · Hack-AI-thon build</span><span>PHP · WooCommerce REST API v3</span></footer>
    </main>
</div>
</body></html>
