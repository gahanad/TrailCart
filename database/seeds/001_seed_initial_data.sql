-- TrailCart Initial Seed Data
-- Idempotent seed script for catalog starter items (INR pricing).
-- Intentionally omits any admin account or hardcoded user password.
-- Runs against the database selected by the active PDO connection.

-- ---------------------------------------------------------------------------
-- Products
-- ---------------------------------------------------------------------------
INSERT INTO `products` (`name`, `slug`, `description`, `category`, `base_price`, `image`, `is_active`)
VALUES
    (
        'Trekking Backpack',
        'trekking-backpack',
        'Weather-resistant ergonomic trekking backpack with ventilated back panel, rain cover, and hydration sleeve.',
        'Backpacks',
        3499.00,
        '/assets/images/trekking-backpack.svg',
        1
    ),
    (
        'Portable Camping Lantern',
        'portable-camping-lantern',
        'USB-rechargeable collapsible LED lantern with dimming modes and hanging carabiner for camp and trail use.',
        'Lighting',
        1299.00,
        '/assets/images/portable-camping-lantern.svg',
        1
    ),
    (
        'Insulated Travel Bottle',
        'insulated-travel-bottle',
        'Double-wall vacuum-insulated stainless steel bottle engineered to keep drinks cold for 24 hours or hot for 12 hours.',
        'Hydration',
        899.00,
        '/assets/images/insulated-travel-bottle.svg',
        1
    )
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `category` = VALUES(`category`),
    `base_price` = VALUES(`base_price`),
    `image` = VALUES(`image`),
    `is_active` = VALUES(`is_active`);

-- ---------------------------------------------------------------------------
-- Product Variants (at least 2 per product, realistic INR prices & stock)
-- ---------------------------------------------------------------------------
INSERT INTO `product_variants` (`product_id`, `sku`, `variant_name`, `attributes`, `price`, `stock_quantity`, `reserved_quantity`, `is_active`)
VALUES
    (
        (SELECT `id` FROM `products` WHERE `slug` = 'trekking-backpack'),
        'TC-BP-40L-OLV',
        '40L - Olive Green',
        JSON_OBJECT('capacity', '40L', 'color', 'Olive Green', 'waterproof', TRUE),
        3499.00,
        25,
        0,
        1
    ),
    (
        (SELECT `id` FROM `products` WHERE `slug` = 'trekking-backpack'),
        'TC-BP-55L-NVY',
        '55L - Navy Blue',
        JSON_OBJECT('capacity', '55L', 'color', 'Navy Blue', 'waterproof', TRUE),
        4299.00,
        14,
        0,
        1
    ),
    (
        (SELECT `id` FROM `products` WHERE `slug` = 'portable-camping-lantern'),
        'TC-CL-300-WHT',
        '300 Lumens - Cool White',
        JSON_OBJECT('lumens', 300, 'light_tone', 'Cool White', 'rechargeable', TRUE),
        1299.00,
        40,
        0,
        1
    ),
    (
        (SELECT `id` FROM `products` WHERE `slug` = 'portable-camping-lantern'),
        'TC-CL-600-WRM',
        '600 Lumens - Warm Amber',
        JSON_OBJECT('lumens', 600, 'light_tone', 'Warm Amber', 'rechargeable', TRUE),
        1899.00,
        18,
        0,
        1
    ),
    (
        (SELECT `id` FROM `products` WHERE `slug` = 'insulated-travel-bottle'),
        'TC-TB-750-BLK',
        '750ml - Matte Black',
        JSON_OBJECT('capacity_ml', 750, 'color', 'Matte Black', 'material', 'Stainless Steel'),
        899.00,
        60,
        0,
        1
    ),
    (
        (SELECT `id` FROM `products` WHERE `slug` = 'insulated-travel-bottle'),
        'TC-TB-1000-STL',
        '1000ml - Brushed Steel',
        JSON_OBJECT('capacity_ml', 1000, 'color', 'Brushed Steel', 'material', 'Stainless Steel'),
        1149.00,
        32,
        0,
        1
    )
ON DUPLICATE KEY UPDATE
    `variant_name` = VALUES(`variant_name`),
    `attributes` = VALUES(`attributes`),
    `price` = VALUES(`price`),
    `stock_quantity` = VALUES(`stock_quantity`),
    `is_active` = VALUES(`is_active`);
