<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$products = load_products();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        set_flash('error', 'Your session token could not be verified. Refresh the page and try again.');
        redirect_to_dashboard();
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_product') {
        $input = normalise_product_input($_POST);
        $id = trim((string) ($_POST['product_id'] ?? ''));
        $isEditing = $id !== '';
        $errors = validate_product($input, $products, $isEditing ? $id : null);

        if ($errors !== []) {
            $_SESSION['form_errors'] = $errors;
            $_SESSION['old_input'] = $input + ['product_id' => $id];
            set_flash('error', 'Please correct the highlighted information and try again.');
            redirect_to_dashboard(['open' => 'product-form']);
        }

        $existingIndex = null;
        foreach ($products as $index => $product) {
            if (($product['id'] ?? '') === $id) {
                $existingIndex = $index;
                break;
            }
        }

        if ($isEditing && $existingIndex === null) {
            set_flash('error', 'The product could not be found. It may already have been removed.');
            redirect_to_dashboard();
        }

        $record = [
            'id' => $isEditing ? $id : 'prd-' . bin2hex(random_bytes(4)),
            'name' => $input['name'],
            'sku' => $input['sku'],
            'category' => $input['category'],
            'price' => round((float) $input['price'], 2),
            'stock' => (int) $input['stock'],
            'status' => $input['status'],
            'attributes' => $input['attributes'],
            'description' => $input['description'],
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($isEditing) {
            $products[$existingIndex] = array_merge($products[$existingIndex], $record);
        } else {
            array_unshift($products, $record);
        }

        if (save_products($products)) {
            set_flash('success', $isEditing ? 'Product updated successfully.' : 'Product added successfully.');
        } else {
            set_flash('error', 'The product could not be saved. Check that the data folder is writable.');
        }
        redirect_to_dashboard();
    }

    if ($action === 'delete_product') {
        $id = trim((string) ($_POST['product_id'] ?? ''));
        $before = count($products);
        $products = array_values(array_filter($products, static fn (array $product): bool => ($product['id'] ?? '') !== $id));

        if (count($products) < $before && save_products($products)) {
            set_flash('success', 'Product deleted successfully.');
        } else {
            set_flash('error', 'The product could not be deleted.');
        }
        redirect_to_dashboard();
    }

    redirect_to_dashboard();
}

$search = trim((string) ($_GET['q'] ?? ''));
$categoryFilter = trim((string) ($_GET['category'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));

$categories = array_values(array_unique(array_filter(array_map(
    static fn (array $product): string => (string) ($product['category'] ?? ''),
    $products
))));
sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

$filteredProducts = array_values(array_filter($products, static function (array $product) use ($search, $categoryFilter, $statusFilter): bool {
    $matchesSearch = $search === ''
        || stripos((string) ($product['name'] ?? ''), $search) !== false
        || stripos((string) ($product['sku'] ?? ''), $search) !== false;
    $matchesCategory = $categoryFilter === '' || ($product['category'] ?? '') === $categoryFilter;
    $matchesStatus = $statusFilter === '' || ($product['status'] ?? '') === $statusFilter;
    return $matchesSearch && $matchesCategory && $matchesStatus;
}));

$totalProducts = count($products);
$activeProducts = count(array_filter($products, static fn (array $product): bool => ($product['status'] ?? '') === 'Active'));
$lowStockProducts = count(array_filter($products, static fn (array $product): bool => (int) ($product['stock'] ?? 0) > 0 && (int) ($product['stock'] ?? 0) <= 10));
$outOfStockProducts = count(array_filter($products, static fn (array $product): bool => (int) ($product['stock'] ?? 0) === 0));
$inventoryValue = array_reduce($products, static fn (float $total, array $product): float => $total + ((float) ($product['price'] ?? 0) * (int) ($product['stock'] ?? 0)), 0.0);

$flash = get_flash();
$formErrors = $_SESSION['form_errors'] ?? [];
$oldInput = $_SESSION['old_input'] ?? [];
unset($_SESSION['form_errors'], $_SESSION['old_input']);
$openFormOnLoad = (($_GET['open'] ?? '') === 'product-form') || $oldInput !== [];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="PIM Studio demo product information management dashboard.">
    <title><?= e(APP_NAME) ?> · Product Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="index.php" aria-label="PIM Studio home">
            <span class="brand-mark"><span></span><span></span><span></span></span>
            <span class="brand-name">pim<span>studio</span></span>
        </a>

        <div class="workspace-label">WORKSPACE</div>
        <nav class="main-nav" aria-label="Main navigation">
            <a class="nav-item active" href="index.php"><span class="nav-icon">▦</span> Overview</a>
            <a class="nav-item" href="index.php#products"><span class="nav-icon">▤</span> Demo products <span class="nav-count"><?= $totalProducts ?></span></a>
            <a class="nav-item" href="integration.php"><span class="nav-icon">↔</span> WooCommerce PIM</a>
            <a class="nav-item nav-item-muted" href="#attributes" data-demo-link><span class="nav-icon">◇</span> Attributes <span class="soon-label">Soon</span></a>
            <a class="nav-item nav-item-muted" href="#categories" data-demo-link><span class="nav-icon">▧</span> Categories <span class="soon-label">Soon</span></a>
        </nav>

        <div class="sidebar-bottom">
            <div class="connection-card">
                <div class="connection-top"><span class="status-dot"></span><span>Local workspace</span></div>
                <p>Your demo catalogue is saved on this computer.</p>
                <a class="connection-tag" href="integration.php">Open WooCommerce integration →</a>
            </div>
            <div class="user-mini">
                <div class="avatar">P</div>
                <div><strong>Project workspace</strong><small>Administrator</small></div>
                <span class="more-dots">•••</span>
            </div>
        </div>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <button class="mobile-menu" id="mobileMenu" aria-label="Open navigation">☰</button>
            <div class="breadcrumb">Workspace <span>/</span> <strong>Overview</strong></div>
            <div class="topbar-right">
                <span class="demo-pill"><span></span> DEMO MODE</span>
                <div class="topbar-divider"></div>
                <div class="topbar-avatar">P</div>
            </div>
        </header>

        <div class="page-wrap">
            <section class="welcome-row">
                <div>
                    <p class="eyebrow">PRODUCT INFORMATION MANAGEMENT</p>
                    <h1>Good work starts with <span>good data.</span></h1>
                    <p class="welcome-subtitle">Manage your product catalogue from one organised workspace.</p>
                </div>
                <button class="button button-primary" id="addProductButton" type="button"><span class="button-plus">＋</span> Add product</button>
            </section>

            <?php if ($flash !== null): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="status">
                    <span><?= $flash['type'] === 'success' ? '✓' : '!' ?></span>
                    <?= e($flash['message']) ?>
                    <button class="alert-close" type="button" aria-label="Dismiss message">×</button>
                </div>
            <?php endif; ?>

            <?php if ($formErrors !== []): ?>
                <div class="validation-box" role="alert">
                    <strong>Please check these fields:</strong>
                    <ul><?php foreach ($formErrors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>

            <section class="stats-grid" aria-label="Catalogue summary">
                <article class="stat-card">
                    <div class="stat-heading"><span>Total products</span><span class="stat-icon purple">▦</span></div>
                    <div class="stat-value"><?= number_format($totalProducts) ?></div>
                    <div class="stat-foot"><span class="stat-dot purple-dot"></span> In your catalogue</div>
                </article>
                <article class="stat-card">
                    <div class="stat-heading"><span>Active products</span><span class="stat-icon green">✓</span></div>
                    <div class="stat-value"><?= number_format($activeProducts) ?></div>
                    <div class="stat-foot"><span class="stat-dot green-dot"></span> Ready for your store</div>
                </article>
                <article class="stat-card">
                    <div class="stat-heading"><span>Low stock</span><span class="stat-icon amber">⌁</span></div>
                    <div class="stat-value"><?= number_format($lowStockProducts) ?></div>
                    <div class="stat-foot"><span class="stat-dot amber-dot"></span> 10 units or fewer</div>
                </article>
                <article class="stat-card">
                    <div class="stat-heading"><span>Inventory value</span><span class="stat-icon blue">$</span></div>
                    <div class="stat-value stat-money"><?= e(format_price($inventoryValue)) ?></div>
                    <div class="stat-foot"><span class="stat-dot blue-dot"></span> Based on listed stock</div>
                </article>
            </section>

            <section class="catalogue-section" id="products">
                <div class="section-heading">
                    <div>
                        <h2>Product catalogue</h2>
                        <p>Keep product details accurate and up to date.</p>
                    </div>
                    <span class="catalogue-total"><?= count($filteredProducts) ?> of <?= $totalProducts ?> products</span>
                </div>

                <form class="filter-bar" method="get" action="index.php">
                    <label class="search-field">
                        <span class="search-icon">⌕</span>
                        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search by product name or SKU..." aria-label="Search products">
                    </label>
                    <label class="filter-select-wrap">
                        <span class="sr-only">Category</span>
                        <select name="category" aria-label="Filter by category">
                            <option value="">All categories</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category) ?>" <?= $categoryFilter === $category ? 'selected' : '' ?>><?= e($category) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="filter-select-wrap status-filter">
                        <span class="sr-only">Status</span>
                        <select name="status" aria-label="Filter by status">
                            <option value="">All statuses</option>
                            <option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Draft" <?= $statusFilter === 'Draft' ? 'selected' : '' ?>>Draft</option>
                        </select>
                    </label>
                    <button class="button button-filter" type="submit">Filter</button>
                    <?php if ($search !== '' || $categoryFilter !== '' || $statusFilter !== ''): ?>
                        <a class="clear-filters" href="index.php">Clear</a>
                    <?php endif; ?>
                </form>

                <div class="table-wrap">
                    <table class="product-table">
                        <thead>
                        <tr>
                            <th class="product-col">PRODUCT</th>
                            <th>SKU</th>
                            <th>CATEGORY</th>
                            <th>PRICE</th>
                            <th>STOCK</th>
                            <th>STATUS</th>
                            <th class="actions-heading">ACTIONS</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if ($filteredProducts === []): ?>
                            <tr><td colspan="7" class="empty-state"><div class="empty-icon">⌕</div><strong>No products found</strong><p>Try changing your search or filters, or add a new product.</p><button class="button button-primary button-small" type="button" id="emptyAddButton">Add your first product</button></td></tr>
                        <?php else: ?>
                            <?php foreach ($filteredProducts as $product): ?>
                                <?php
                                $stock = (int) ($product['stock'] ?? 0);
                                $stockClass = $stock === 0 ? 'stock-out' : ($stock <= 10 ? 'stock-low' : 'stock-good');
                                $editPayload = base64_encode((string) json_encode($product, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                                ?>
                                <tr>
                                    <td>
                                        <div class="product-cell">
                                            <div class="product-thumb thumb-<?= (int) (sprintf('%u', crc32((string) $product['category'])) % 5) ?>"><?= e(product_initials((string) $product['name'])) ?></div>
                                            <div class="product-info"><strong><?= e($product['name']) ?></strong><small>Updated <?= e(date('M j, Y', strtotime((string) ($product['updated_at'] ?? 'now')))) ?></small></div>
                                        </div>
                                    </td>
                                    <td><span class="sku-text"><?= e($product['sku']) ?></span></td>
                                    <td><span class="category-chip"><?= e($product['category']) ?></span></td>
                                    <td class="price-text"><?= e(format_price($product['price'] ?? 0)) ?></td>
                                    <td><span class="stock-value <?= e($stockClass) ?>"><span></span><?= $stock ?> <?= $stock === 1 ? 'unit' : 'units' ?></span></td>
                                    <td><span class="status-pill <?= ($product['status'] ?? '') === 'Active' ? 'status-active' : 'status-draft' ?>"><span></span><?= e($product['status'] ?? 'Draft') ?></span></td>
                                    <td>
                                        <div class="row-actions">
                                            <button class="icon-button edit-product" type="button" data-product="<?= e($editPayload) ?>" aria-label="Edit <?= e($product['name']) ?>" title="Edit product">✎</button>
                                            <form method="post" class="delete-form" onsubmit="return confirm('Delete this product from the demo catalogue?');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_product">
                                                <input type="hidden" name="product_id" value="<?= e($product['id']) ?>">
                                                <button class="icon-button delete-button" type="submit" aria-label="Delete <?= e($product['name']) ?>" title="Delete product">⌫</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="table-footer"><span>Showing <?= count($filteredProducts) ?> products</span><span class="data-note"><span class="tiny-lock">◈</span> Demo data is stored locally in this project</span></div>
            </section>

            <section class="next-step-banner">
                <div class="next-icon">↗</div>
                <div><strong>Ready to manage your live store?</strong><p>Open the WooCommerce PIM workspace to connect your store and manage real product records.</p></div>
                <a class="next-step-label" href="integration.php">OPEN INTEGRATION →</a>
            </section>
            <footer class="footer"><span>© <?= date('Y') ?> PIM Studio</span><span>Built for your Hack-AI-thon practice project</span></footer>
        </div>
    </main>
</div>

<div class="modal-backdrop" id="productModal" aria-hidden="true">
    <section class="product-modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-header">
            <div><p class="eyebrow">CATALOGUE MANAGEMENT</p><h2 id="modalTitle">Add product</h2><p>Enter the key information for this product.</p></div>
            <button class="modal-close" id="closeModalButton" type="button" aria-label="Close dialog">×</button>
        </div>
        <form method="post" id="productForm" class="product-form" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_product">
            <input type="hidden" name="product_id" id="productId" value="<?= e($oldInput['product_id'] ?? '') ?>">
            <div class="form-grid">
                <label class="form-field form-field-wide"><span>Product name <b>*</b></span><input type="text" name="name" id="productName" maxlength="120" placeholder="e.g. Everyday Cotton T-Shirt" required value="<?= e($oldInput['name'] ?? '') ?>"></label>
                <label class="form-field"><span>SKU <b>*</b></span><input type="text" name="sku" id="productSku" maxlength="50" placeholder="e.g. APP-TS-001" required value="<?= e($oldInput['sku'] ?? '') ?>"><small>Unique product identifier</small></label>
                <label class="form-field"><span>Category <b>*</b></span><input type="text" name="category" id="productCategory" list="categoryOptions" maxlength="60" placeholder="e.g. Apparel" required value="<?= e($oldInput['category'] ?? '') ?>"><datalist id="categoryOptions"><?php foreach ($categories as $category): ?><option value="<?= e($category) ?>"><?php endforeach; ?></datalist></label>
                <label class="form-field"><span>Price (USD) <b>*</b></span><div class="input-prefix"><span>$</span><input type="number" name="price" id="productPrice" min="0" step="0.01" placeholder="0.00" required value="<?= e($oldInput['price'] ?? '') ?>"></div></label>
                <label class="form-field"><span>Stock quantity <b>*</b></span><input type="number" name="stock" id="productStock" min="0" step="1" placeholder="0" required value="<?= e($oldInput['stock'] ?? '0') ?>"></label>
                <label class="form-field"><span>Status</span><select name="status" id="productStatus"><option value="Active" <?= ($oldInput['status'] ?? 'Active') === 'Active' ? 'selected' : '' ?>>Active</option><option value="Draft" <?= ($oldInput['status'] ?? '') === 'Draft' ? 'selected' : '' ?>>Draft</option></select></label>
                <label class="form-field form-field-wide"><span>Product attributes</span><input type="text" name="attributes" id="productAttributes" maxlength="250" placeholder="e.g. Size: S, M, L | Colour: Black" value="<?= e($oldInput['attributes'] ?? '') ?>"><small>Describe details such as size, colour, material or capacity.</small></label>
                <label class="form-field form-field-wide"><span>Description</span><textarea name="description" id="productDescription" rows="3" maxlength="1000" placeholder="Write a short product description..."><?= e($oldInput['description'] ?? '') ?></textarea></label>
            </div>
            <div class="modal-footer"><span class="required-note"><b>*</b> Required fields</span><div><button class="button button-secondary" type="button" id="cancelModalButton">Cancel</button><button class="button button-primary" type="submit" id="saveProductButton">Save product</button></div></div>
        </form>
    </section>
</div>
<script>
window.PIM_APP = {
    openFormOnLoad: <?= $openFormOnLoad ? 'true' : 'false' ?>,
    oldInput: <?= json_encode($oldInput, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}' ?>
};
</script>
<script src="assets/js/app.js" defer></script>
</body>
</html>
