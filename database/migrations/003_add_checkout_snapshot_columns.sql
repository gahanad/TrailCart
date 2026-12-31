-- TrailCart Step 5: Checkout Delivery Address & Variant Snapshot Columns
-- Target Engine: MySQL 8.0+ / InnoDB / utf8mb4
-- Preserves all existing Step 1 order, payment, and webhook tables.
-- Runs against the database selected by the active PDO connection.

ALTER TABLE `orders`
    ADD COLUMN `shipping_name` VARCHAR(120) NULL AFTER `currency`,
    ADD COLUMN `shipping_phone` VARCHAR(20) NULL AFTER `shipping_name`,
    ADD COLUMN `shipping_address_line` VARCHAR(255) NULL AFTER `shipping_phone`,
    ADD COLUMN `shipping_city` VARCHAR(100) NULL AFTER `shipping_address_line`,
    ADD COLUMN `shipping_state` VARCHAR(100) NULL AFTER `shipping_city`,
    ADD COLUMN `shipping_postal_code` VARCHAR(20) NULL AFTER `shipping_state`;

ALTER TABLE `order_items`
    ADD COLUMN `variant_name` VARCHAR(150) NULL AFTER `product_name`;
