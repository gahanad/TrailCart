-- TrailCart Step 7: Admin Audit Logs for Inventory Adjustments & Order Status Changes
-- Target Engine: MySQL 8.0+ / InnoDB / utf8mb4
-- Runs against the database selected by the active PDO connection.

CREATE TABLE IF NOT EXISTS `inventory_adjustments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `variant_id` BIGINT UNSIGNED NOT NULL,
    `admin_user_id` BIGINT UNSIGNED NOT NULL,
    `old_quantity` INT UNSIGNED NOT NULL,
    `new_quantity` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_inventory_adjustments_variant_created` (`variant_id`, `created_at`),
    KEY `idx_inventory_adjustments_admin` (`admin_user_id`),
    CONSTRAINT `fk_inventory_adjustments_variant`
        FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT `fk_inventory_adjustments_admin`
        FOREIGN KEY (`admin_user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `order_status_history` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` BIGINT UNSIGNED NOT NULL,
    `changed_by_user_id` BIGINT UNSIGNED NULL,
    `old_status` VARCHAR(32) NOT NULL,
    `new_status` VARCHAR(32) NOT NULL,
    `note` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_order_status_history_order_created` (`order_id`, `created_at`),
    KEY `idx_order_status_history_admin` (`changed_by_user_id`),
    CONSTRAINT `fk_order_status_history_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,
    CONSTRAINT `fk_order_status_history_admin`
        FOREIGN KEY (`changed_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
