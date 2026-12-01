<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once __DIR__ . '/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Seed the demo catalogue the first time the application is opened.
if (!is_file(DATA_FILE)) {
    $seedProducts = [
        [
            'id' => 'prd-1001', 'name' => 'Everyday Cotton T-Shirt', 'sku' => 'APP-TS-001',
            'category' => 'Apparel', 'price' => 19.99, 'stock' => 48, 'status' => 'Active',
            'attributes' => 'Size: S, M, L, XL | Colour: White, Black',
            'description' => 'A comfortable cotton T-shirt for everyday wear.',
            'updated_at' => date('Y-m-d H:i:s'),
        ],
        [
            'id' => 'prd-1002', 'name' => 'Canvas Everyday Backpack', 'sku' => 'BAG-024',
            'category' => 'Accessories', 'price' => 42.50, 'stock' => 7, 'status' => 'Active',
            'attributes' => 'Colour: Sand | Capacity: 18 L',
            'description' => 'A lightweight canvas backpack with a simple everyday design.',
            'updated_at' => date('Y-m-d H:i:s'),
        ],
        [
            'id' => 'prd-1003', 'name' => 'Classic Running Shoes', 'sku' => 'FTW-RUN-09',
            'category' => 'Footwear', 'price' => 64.00, 'stock' => 0, 'status' => 'Draft',
            'attributes' => 'Size: 7, 8, 9, 10 | Colour: Navy',
            'description' => 'A versatile running shoe for daily training.',
            'updated_at' => date('Y-m-d H:i:s'),
        ],
        [
            'id' => 'prd-1004', 'name' => 'Wireless Desk Lamp', 'sku' => 'HOM-LMP-14',
            'category' => 'Home & Living', 'price' => 35.75, 'stock' => 21, 'status' => 'Active',
            'attributes' => 'Colour: Graphite | Power: USB-C',
            'description' => 'A compact rechargeable lamp for a study desk or bedside table.',
            'updated_at' => date('Y-m-d H:i:s'),
        ],
        [
            'id' => 'prd-1005', 'name' => 'Stainless Steel Water Bottle', 'sku' => 'ACC-BTL-02',
            'category' => 'Accessories', 'price' => 24.00, 'stock' => 13, 'status' => 'Active',
            'attributes' => 'Capacity: 750 ml | Colour: Silver',
            'description' => 'A reusable insulated bottle for daily use.',
            'updated_at' => date('Y-m-d H:i:s'),
        ],
    ];
    save_products($seedProducts);
}
