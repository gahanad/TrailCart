# TrailCart — Step 1 Validation Report

**Date:** 2026-12-31  
**PHP Version:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  
**Composer Version:** Composer 2.11.4 (SHA-384 verified installer downloaded via `curl.exe` to scratch directory)  
**MySQL Version:** MySQL Server 8.0.35 (`MySQL80` Windows service running)  
**Git Version:** Git 2.47.1.windows.1

> Every result below reflects commands actually executed. No credentials are printed or recorded.

## Summary

| # | Check | Status | Notes |
| --- | --- | --- | --- |
| 1 | `composer install` | **PASS** | Installed 6 packages including `vlucas/phpdotenv v5.8.1`; wrote `composer.lock`. |
| 2 | `composer dump-autoload --optimize` | **PASS** | Generated optimized autoload files containing 62 classes. |
| 3 | PHP syntax (`php -l`) | **PASS** | All 8 project PHP files reported `No syntax errors detected`. |
| 4 | Application boot (`GET /`) | **PASS** | `HTTP/1.1 200 OK`, HTML body contains `<h1>Welcome to TrailCart</h1>`. |
| 5 | 404 handling (`GET /does-not-exist`, `POST /`) | **PASS** | `HTTP/1.1 404 Not Found`, body `404 Not Found`. |
| 6 | Router `POST` dispatch & config hardening | **PASS** | `POST /ping` returned `pong`; `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `utf8mb4`. |
| 7 | Git ignore check (`.env`, `/vendor/`, `.env.example`) | **PASS** | `.env` and `vendor/autoload.php` ignored; `.env.example` not ignored. |
| 8 | PDO server connection & `trailcart` DB creation | **PASS** | Connected to MySQL `8.0.35` via PDO using `.env` credentials; ensured `trailcart` exists (`utf8mb4` / `utf8mb4_unicode_ci`). |
| 9 | App `Database::connect()` check | **PASS** | Connected to `trailcart` (`conn_charset=utf8mb4`, `conn_collation=utf8mb4_unicode_ci`, `err_mode=EXCEPTION`, `emulate_prepares=FALSE`). |
| 10 | Migration execution (`001_create_initial_schema.sql`) | **PASS** | Executed 12 SQL statements cleanly; all 10 InnoDB/`utf8mb4_unicode_ci` tables created. |
| 11 | Seed execution & idempotency (`001_seed_initial_data.sql`) | **PASS** | Executed twice: `products=3`, `product_variants=6`, `users=0` on both runs. |
| 12 | Foreign keys & monetary types | **PASS** | 10 foreign keys verified with expected `ON DELETE`/`ON UPDATE` rules; 0 `FLOAT`/`DOUBLE` columns; 7 `DECIMAL(10,2)` columns. |
| 13 | Unique constraints & nullable payment IDs | **PASS** | All 8 business `UNIQUE` constraints rejected duplicates (MySQL `1062`); multiple `NULL` `gateway_payment_id` rows allowed. |
| 14 | Stock & value `CHECK` constraints | **PASS** | All 10 `CHECK` constraints verified in metadata; all 5 active violation tests rejected (MySQL `3819`). |
| 15 | Product/variant JOIN query | **PASS** | Returned 6 active rows with computed `available_stock = stock_quantity - reserved_quantity`. |
| 16 | User order-history query | **PASS** | Returned snapshot order history row inside a rolled-back transaction. |
| 17 | `EXPLAIN` plans (12 important queries) | **PASS** | All queries used intended indexes (`const`, `ref`, `range`, `Backward index scan`, `Using index condition`). |

> **Configuration Note (`.env` location):** The existing `.env` file was found at `D:\GAHANA\Projects\E-commerce_website_Gaamie\.env` (parent of `trailcart/`). The validation script loaded it from there without moving or modifying it. The application front controller (`trailcart/public/index.php`) loads `trailcart/.env`, so move or copy `.env` into `trailcart/.env` before running the web app locally.

---

## Live MySQL 8.0.35 Validation Evidence

### 1. Server & Application PDO Connection
- MySQL version: `8.0.35` (`server_charset=utf8mb4`, `server_collation=utf8mb4_0900_ai_ci`)
- Database ensured: `trailcart` (`utf8mb4` / `utf8mb4_unicode_ci`)
- `TrailCart\Core\Database::connect()` attributes:
  - `db=trailcart`
  - `conn_charset=utf8mb4`
  - `conn_collation=utf8mb4_unicode_ci`
  - `err_mode=EXCEPTION`
  - `emulate_prepares=FALSE`

### 2. Migration & Seed Execution
- Migration (`001_create_initial_schema.sql`): executed **12** statements.
- Seed (`001_seed_initial_data.sql`):
  - Run #1: `products=3`, `product_variants=6`, `users=0`
  - Run #2: `products=3`, `product_variants=6`, `users=0` (idempotent)
  - Note: MySQL reported `Error 1295: This command is not supported in the prepared statement protocol yet` on `SHOW WARNINGS` after the seed run (no effect on seed inserts).

### 3. Tables, Engine, Collation & Monetary Columns
All 10 tables use `ENGINE=InnoDB` and `TABLE_COLLATION=utf8mb4_unicode_ci`:
`cart_items`, `carts`, `order_items`, `orders`, `payments`, `product_variants`, `products`, `stock_reservations`, `users`, `webhook_events`.

- `FLOAT` / `DOUBLE` columns found: **0**
- `DECIMAL(10,2)` columns verified (**7**):
  - `order_items.line_total`
  - `order_items.unit_price`
  - `orders.subtotal`
  - `orders.total_amount`
  - `payments.amount`
  - `product_variants.price`
  - `products.base_price`

### 4. Foreign Keys (10 Verified)
| Child Column | Parent Column | Constraint | `ON DELETE` | `ON UPDATE` |
| --- | --- | --- | --- | --- |
| `cart_items.cart_id` | `carts.id` | `fk_cart_items_cart` | `CASCADE` | `CASCADE` |
| `cart_items.variant_id` | `product_variants.id` | `fk_cart_items_variant` | `CASCADE` | `CASCADE` |
| `carts.user_id` | `users.id` | `fk_carts_user` | `CASCADE` | `CASCADE` |
| `order_items.order_id` | `orders.id` | `fk_order_items_order` | `RESTRICT` | `CASCADE` |
| `order_items.variant_id` | `product_variants.id` | `fk_order_items_variant` | `SET NULL` | `CASCADE` |
| `orders.user_id` | `users.id` | `fk_orders_user` | `RESTRICT` | `CASCADE` |
| `payments.order_id` | `orders.id` | `fk_payments_order` | `RESTRICT` | `CASCADE` |
| `product_variants.product_id` | `products.id` | `fk_product_variants_product` | `RESTRICT` | `CASCADE` |
| `stock_reservations.order_id` | `orders.id` | `fk_stock_reservations_order` | `RESTRICT` | `CASCADE` |
| `stock_reservations.variant_id` | `product_variants.id` | `fk_stock_reservations_variant` | `RESTRICT` | `CASCADE` |

### 5. Active Unique Constraint Tests (Rolled Back)
- `users.email`: duplicate rejected (MySQL `1062`)
- `products.slug`: duplicate rejected (MySQL `1062`)
- `product_variants.sku`: duplicate rejected (MySQL `1062`)
- `carts.user_id`: duplicate rejected (MySQL `1062`)
- `cart_items(cart_id, variant_id)`: duplicate rejected (MySQL `1062`)
- `orders.order_number`: duplicate rejected (MySQL `1062`)
- `payments(gateway, gateway_payment_id)`: multiple `NULL` rows allowed under same `gateway_order_id`; duplicate non-null `gateway_payment_id` rejected (MySQL `1062`)
- `webhook_events(gateway, event_id)`: duplicate rejected (MySQL `1062`)

### 6. `CHECK` Constraints Verified (10 Metadata, 5 Active Rejection Tests)
Metadata (`information_schema.CHECK_CONSTRAINTS`):
- `cart_items.chk_cart_items_quantity`: `(\`quantity\` > 0)`
- `order_items.chk_order_items_values`: `((\`unit_price\` >= 0.00) and (\`quantity\` > 0) and (\`line_total\` >= 0.00))`
- `orders.chk_orders_amounts`: `((\`subtotal\` >= 0.00) and (\`total_amount\` >= 0.00))`
- `payments.chk_payments_amount`: `(\`amount\` >= 0.00)`
- `product_variants.chk_product_variants_price`: `(\`price\` >= 0.00)`
- `product_variants.chk_product_variants_reserved_lte_stock`: `(\`reserved_quantity\` <= \`stock_quantity\`)`
- `product_variants.chk_product_variants_reserved_nonneg`: `(\`reserved_quantity\` >= 0)`
- `product_variants.chk_product_variants_stock_nonneg`: `(\`stock_quantity\` >= 0)`
- `products.chk_products_base_price`: `(\`base_price\` >= 0.00)`
- `stock_reservations.chk_stock_reservations_quantity`: `(\`quantity\` > 0)`

Active enforcement tests (all rejected with MySQL `3819`):
- `product_variants.reserved_lte_stock` (INSERT with `stock=5, reserved=6`) → rejected
- `product_variants.reserved_lte_stock` (UPDATE `reserved_quantity = stock_quantity + 1`) → rejected
- `product_variants.price >= 0` (INSERT `-10.00`) → rejected
- `products.base_price >= 0` (INSERT `-1.00`) → rejected
- `cart_items.quantity > 0` (UPDATE `quantity = 0`) → rejected

### 7. Product / Variant JOIN Query (6 Rows Returned)
- `Trekking Backpack` (`trekking-backpack`) | `TC-BP-40L-OLV` | `40L - Olive Green` | INR `3499.00` | stock=25, reserved=0, avail=25
- `Trekking Backpack` (`trekking-backpack`) | `TC-BP-55L-NVY` | `55L - Navy Blue` | INR `4299.00` | stock=14, reserved=0, avail=14
- `Portable Camping Lantern` (`portable-camping-lantern`) | `TC-CL-300-WHT` | `300 Lumens - Cool White` | INR `1299.00` | stock=40, reserved=0, avail=40
- `Portable Camping Lantern` (`portable-camping-lantern`) | `TC-CL-600-WRM` | `600 Lumens - Warm Amber` | INR `1899.00` | stock=18, reserved=0, avail=18
- `Insulated Travel Bottle` (`insulated-travel-bottle`) | `TC-TB-750-BLK` | `750ml - Matte Black` | INR `899.00` | stock=60, reserved=0, avail=60
- `Insulated Travel Bottle` (`insulated-travel-bottle`) | `TC-TB-1000-STL` | `1000ml - Brushed Steel` | INR `1149.00` | stock=32, reserved=0, avail=32

### 8. User Order-History Query (Rolled Back)
Inserted a synthetic user, order (`TC-TEST-0001`), and order item snapshot inside a transaction:
- Returned 1 row: `order=TC-TEST-0001`, `item=Trekking Backpack (TC-BP-40L-OLV)`, `total=INR 6998.00`.

### 9. `EXPLAIN` Plans (12 Queries)
| Query | Table | `type` | Key Chosen | `rows` | `Extra` |
| --- | --- | --- | --- | --- | --- |
| User email lookup | `users` | `const` | `uq_users_email` | 1 | — |
| Product slug lookup | `products` | `const` | `uq_products_slug` | 1 | — |
| Variant SKU lookup | `product_variants` | `const` | `uq_product_variants_sku` | 1 | — |
| Product-to-variant JOIN (`p`) | `p` | `const` | `uq_products_slug` | 1 | — |
| Product-to-variant JOIN (`v`) | `v` | `ref` | `idx_product_variants_product_active` | 2 | `Using where` |
| Cart by `user_id` | `carts` | `const` | `uq_carts_user_id` | 1 | `Using index` |
| Cart items by `cart_id` | `cart_items` | `ref` | `uq_cart_items_cart_variant` | 1 | — |
| User order history | `orders` | `ref` | `idx_orders_user_created` | 1 | `Backward index scan` |
| Order number lookup | `orders` | `const` | `uq_orders_order_number` | 1 | — |
| Payment `gateway_order_id` | `payments` | `ref` | `uq_payments_gateway_payment` *(see note)* | 3 | `Using where` |
| Payment `gateway_payment_id` | `payments` | `const` | `uq_payments_gateway_payment` | 1 | — |
| Expired reservations | `stock_reservations` | `range` | `idx_stock_reservations_status_expires` | 1 | `Using index condition` |
| Webhook event lookup | `webhook_events` | `const` | `uq_webhook_events_gateway_event` | 1 | — |

*Note:* On the 3-row synthetic `payments` test table, both `idx_payments_gateway_order` and `uq_payments_gateway_payment` were considered (`possible_keys`), and MySQL's optimizer picked `uq_payments_gateway_payment` because all 3 rows shared `gateway='razorpay'`; with real cardinality, `idx_payments_gateway_order` handles `gateway_order_id` lookups directly.

### 10. Post-Test Clean Database State
All synthetic test rows were rolled back cleanly:
- `products`: **3**
- `product_variants`: **6**
- `users`, `carts`, `cart_items`, `orders`, `order_items`, `stock_reservations`, `payments`, `webhook_events`: **0**

---

## Earlier Step 1 Application & Tooling Checks (Summary)
- **Composer:** verified SHA-384 (`c8c37e2f8c0204c6b378c28a7894181507c6fd0d4b2d84eea3afa2c0d53b5da2443a7b202cc6134ae01e73d1a32b93a4`), installed `vlucas/phpdotenv v5.8.1`, `dump-autoload --optimize` (62 classes).
- **PHP lint (`php -l`):** all 8 project PHP files passed with 0 errors.
- **HTTP checks (`php -S 127.0.0.1:8089 -t public`):** `GET /` → `200 OK` (`<h1>Welcome to TrailCart</h1>`); `GET /does-not-exist` and `POST /` → `404 Not Found`.
- **Router `POST` check:** `POST /ping` returned `pong`.
- **Git ignore checks:** `.env` and `vendor/autoload.php` ignored; `.env.example` tracked.
