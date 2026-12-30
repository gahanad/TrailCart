-- TrailCart Step 2: Authentication Rate Limiting
-- Target Engine: MySQL 8.0+ / InnoDB / utf8mb4
-- Tracks login attempts to enforce temporary lockouts after 5 failed attempts in 15 minutes.
-- Runs against the database selected by the active PDO connection.

CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(255) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `successful` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_login_attempts_email_ip_success_time` (`email`, `ip_address`, `successful`, `attempted_at`),
    KEY `idx_login_attempts_ip_success_time` (`ip_address`, `successful`, `attempted_at`),
    KEY `idx_login_attempts_attempted_at` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
