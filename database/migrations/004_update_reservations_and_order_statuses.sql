-- TrailCart Step 6: Inventory Reservation Lifecycle & Late-Payment Resolution
-- Target Engine: MySQL 8.0+ / InnoDB / utf8mb4
-- Reuses existing stock_reservations and product_variants tables (no duplicate stock columns).
-- Runs against the database selected by the active PDO connection.
--
-- Inventory semantics on product_variants:
--   stock_quantity    = physical stock on hand
--   reserved_quantity = units currently held by active unpaid checkout reservations
--   available stock   = stock_quantity - reserved_quantity (CHECK enforces >= 0)

ALTER TABLE `stock_reservations`
    MODIFY COLUMN `status` ENUM('active', 'confirmed', 'released', 'expired') NOT NULL DEFAULT 'active',
    ADD COLUMN `reserved_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `expires_at`,
    ADD COLUMN `released_at` DATETIME NULL AFTER `reserved_at`,
    ADD COLUMN `confirmed_at` DATETIME NULL AFTER `released_at`,
    ADD UNIQUE KEY `uq_stock_reservations_order_variant` (`order_id`, `variant_id`);

ALTER TABLE `orders`
    MODIFY COLUMN `order_status` ENUM(
        'pending',
        'confirmed',
        'processing',
        'shipped',
        'delivered',
        'cancelled',
        'manual_resolution'
    ) NOT NULL DEFAULT 'pending';
