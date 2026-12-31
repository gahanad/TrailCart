# TrailCart — Database Design Documentation

**Source of Truth:** `database/migrations/001`–`006` and `app/Core/MigrationRunner.php`  
**Target Engine:** MySQL 8.0.1+ (InnoDB, `utf8mb4_unicode_ci`)  
**Monetary Precision:** `DECIMAL(10,2)` exclusively (never `FLOAT` or `DOUBLE`)  
**Database Portability:** Zero hardcoded `USE` or `CREATE DATABASE` statements; migrations execute against the active PDO database.

---

## 1. Entity-Relationship Diagram

```mermaid
erDiagram
    users ||--o| carts : "has one"
    users ||--o{ orders : "places"
    users ||--o{ inventory_adjustments : "performs"
    users ||--o{ order_status_history : "records"

    products ||--o{ product_variants : "has SKUs"
    product_variants ||--o{ cart_items : "in cart"
    product_variants ||--o{ order_items : "snapshot ref"
    product_variants ||--o{ stock_reservations : "reserved"
    product_variants ||--o{ inventory_adjustments : "adjusted"

    carts ||--o{ cart_items : "contains"

    orders ||--o{ order_items : "contains snapshots"
    orders ||--o{ stock_reservations : "holds stock"
    orders ||--o{ payments : "payment attempts"
    orders ||--o{ order_status_history : "audit trail"
```

Standalone operational tables: `login_attempts`, `webhook_events`, `schema_migrations`.

---

## 2. Application Tables (13 + Tracker)

### `users` *(001)*
Stores customers and admins. Accounts with historical orders should be deactivated (`is_active = 0`), not deleted.
- **Columns:** `id` (PK), `name`, `email`, `password` (bcrypt/argon2 hash), `role` (`ENUM('customer','admin')`, default `'customer'`), `is_active` (`TINYINT(1)`), `created_at`, `updated_at`
- **Constraints:** `UNIQUE uq_users_email (email)`

### `login_attempts` *(002)*
Tracks login attempts for rate limiting (`5` failed attempts / `15 min`).
- **Columns:** `id` (PK), `email`, `ip_address` (`VARCHAR(45)` for IPv4/IPv6), `attempted_at`, `successful` (`TINYINT(1)`)
- **Indexes:** `idx_login_attempts_email_ip_success_time`, `idx_login_attempts_ip_success_time`, `idx_login_attempts_attempted_at`

### `products` *(001)*
Top-level travel gear catalogue entries.
- **Columns:** `id` (PK), `name`, `slug`, `description`, `category`, `base_price` (`DECIMAL(10,2)`), `image`, `is_active`, `created_at`, `updated_at`
- **Constraints & Indexes:** `UNIQUE uq_products_slug (slug)`, `KEY idx_products_category_active (category, is_active)`, `CHECK (base_price >= 0.00)`

### `product_variants` *(001)*
Sellable SKUs belonging to a product.
- **Columns:** `id` (PK), `product_id` (FK), `sku`, `variant_name`, `attributes` (`JSON`), `price` (`DECIMAL(10,2)`), `stock_quantity` (`INT UNSIGNED`), `reserved_quantity` (`INT UNSIGNED`), `is_active`, `created_at`, `updated_at`
- **Foreign Key:** `fk_product_variants_product` → `products(id)` (`ON DELETE RESTRICT`, `ON UPDATE CASCADE`)
- **Constraints & Indexes:** `UNIQUE uq_product_variants_sku (sku)`, `KEY idx_product_variants_product_active (product_id, is_active)`, `CHECK (price >= 0.00)`, `CHECK (stock_quantity >= 0)`, `CHECK (reserved_quantity >= 0)`, `CHECK (reserved_quantity <= stock_quantity)`

### `carts` *(001)*
Persistent DB cart for authenticated users (strictly one per user).
- **Columns:** `id` (PK), `user_id` (FK), `created_at`, `updated_at`
- **Foreign Key:** `fk_carts_user` → `users(id)` (`ON DELETE CASCADE`, `ON UPDATE CASCADE`)
- **Constraints:** `UNIQUE uq_carts_user_id (user_id)`

### `cart_items` *(001)*
Line items inside a user's cart. Authoritative prices are never stored here.
- **Columns:** `id` (PK), `cart_id` (FK), `variant_id` (FK), `quantity` (`INT UNSIGNED`), `created_at`, `updated_at`
- **Foreign Keys:** `fk_cart_items_cart` → `carts(id)` (`CASCADE`), `fk_cart_items_variant` → `product_variants(id)` (`CASCADE`)
- **Constraints & Indexes:** `UNIQUE uq_cart_items_cart_variant (cart_id, variant_id)`, `KEY idx_cart_items_variant_id`, `CHECK (quantity > 0)`

### `orders` *(001, 003, 004, 006)*
Historical customer orders with decoupled `payment_status` and `order_status`, delivery snapshot, and GA4 purchase tracking flag.
- **Columns:**
  - Core *(001)*: `id` (PK), `user_id` (FK), `order_number`, `subtotal`, `total_amount`, `currency` (`CHAR(3)` default `'INR'`), `payment_status`, `order_status`, `created_at`, `updated_at`
  - Delivery snapshot *(003)*: `shipping_name`, `shipping_phone`, `shipping_address_line`, `shipping_city`, `shipping_state`, `shipping_postal_code`
  - Analytics *(006)*: `ga4_purchase_sent_at` (`DATETIME NULL`)
- **Enums:**
  - `payment_status`: `'pending'`, `'authorized'`, `'paid'`, `'failed'`, `'refunded'`, `'partially_refunded'`
  - `order_status` *(updated in 004)*: `'pending'`, `'confirmed'`, `'processing'`, `'shipped'`, `'delivered'`, `'cancelled'`, `'manual_resolution'`
- **Foreign Key:** `fk_orders_user` → `users(id)` (`ON DELETE RESTRICT`, `ON UPDATE CASCADE`)
- **Constraints & Indexes:** `UNIQUE uq_orders_order_number (order_number)`, `KEY idx_orders_user_created (user_id, created_at, id)`, `CHECK (subtotal >= 0.00 AND total_amount >= 0.00)`

### `order_items` *(001, 003)*
Immutable historical snapshots of purchased items.
- **Columns:** `id` (PK), `order_id` (FK), `variant_id` (nullable FK), `product_name`, `variant_name` *(003)*, `sku`, `unit_price`, `quantity`, `line_total`, `created_at`
- **Foreign Keys:** `fk_order_items_order` → `orders(id)` (`ON DELETE RESTRICT`), `fk_order_items_variant` → `product_variants(id)` (`ON DELETE SET NULL`)
- **Constraints & Indexes:** `KEY idx_order_items_order_id`, `KEY idx_order_items_variant_id`, `CHECK (unit_price >= 0.00 AND quantity > 0 AND line_total >= 0.00)`

### `stock_reservations` *(001, 004)*
Temporary inventory holds created during checkout before payment capture or expiry.
- **Columns:** `id` (PK), `order_id` (FK), `variant_id` (FK), `quantity`, `status` (`ENUM('active','confirmed','released','expired')`), `expires_at`, `reserved_at` *(004)*, `released_at` *(004)*, `confirmed_at` *(004)*, `created_at`, `updated_at`
- **Foreign Keys:** `fk_stock_reservations_order` → `orders(id)` (`RESTRICT`), `fk_stock_reservations_variant` → `product_variants(id)` (`RESTRICT`)
- **Constraints & Indexes:** `UNIQUE uq_stock_reservations_order_variant (order_id, variant_id)`, `KEY idx_stock_reservations_status_expires (status, expires_at)`, `KEY idx_stock_reservations_order_id`, `KEY idx_stock_reservations_variant_id`, `CHECK (quantity > 0)`

### `payments` *(001)*
Tracks Razorpay order/payment attempts per order. `gateway_order_id` is non-unique to allow retry attempts; `gateway_payment_id` is unique per gateway (MySQL allows multiple `NULL`s).
- **Columns:** `id` (PK), `order_id` (FK), `gateway` (default `'razorpay'`), `gateway_order_id`, `gateway_payment_id`, `amount`, `currency`, `status` (`ENUM('created','pending','authorized','captured','failed','refunded','partially_refunded')`), `signature_verified` (`TINYINT(1)`), `created_at`, `updated_at`
- **Foreign Key:** `fk_payments_order` → `orders(id)` (`ON DELETE RESTRICT`)
- **Constraints & Indexes:** `UNIQUE uq_payments_gateway_payment (gateway, gateway_payment_id)`, `KEY idx_payments_gateway_order (gateway, gateway_order_id)`, `KEY idx_payments_order_id`, `CHECK (amount >= 0.00)`

### `webhook_events` *(001)*
Idempotency and processing audit log for payment gateway webhooks.
- **Columns:** `id` (PK), `gateway`, `event_id`, `event_type`, `payload` (`JSON`), `processing_status` (`ENUM('received','processing','processed','failed','ignored')`), `received_at`, `processed_at`, `error_message`
- **Constraints & Indexes:** `UNIQUE uq_webhook_events_gateway_event (gateway, event_id)`, `KEY idx_webhook_events_status_received (processing_status, received_at)`

### `inventory_adjustments` *(005)*
Immutable audit log for admin physical stock adjustments (`reserved_quantity` is never directly edited).
- **Columns:** `id` (PK), `variant_id` (FK), `admin_user_id` (FK), `old_quantity`, `new_quantity`, `reason`, `created_at`
- **Foreign Keys:** `fk_inventory_adjustments_variant` → `product_variants(id)` (`RESTRICT`), `fk_inventory_adjustments_admin` → `users(id)` (`RESTRICT`)
- **Indexes:** `idx_inventory_adjustments_variant_created`, `idx_inventory_adjustments_admin`

### `order_status_history` *(005)*
Immutable audit trail for admin order status transitions.
- **Columns:** `id` (PK), `order_id` (FK), `changed_by_user_id` (nullable FK), `old_status`, `new_status`, `note`, `created_at`
- **Foreign Keys:** `fk_order_status_history_order` → `orders(id)` (`RESTRICT`), `fk_order_status_history_admin` → `users(id)` (`SET NULL`)
- **Indexes:** `idx_order_status_history_order_created`, `idx_order_status_history_admin`

### `schema_migrations` *(created by `MigrationRunner`)*
Tracks executed SQL migrations for portable, idempotent deployments.
- **Columns:** `id` (PK), `migration` (`VARCHAR(255)`), `executed_at` (`DATETIME`)
- **Constraints:** `UNIQUE uq_schema_migrations_migration (migration)`

---

## 3. Inventory Reservation Model

No duplicate stock columns exist:
- `stock_quantity` = physical inventory on hand
- `reserved_quantity` = units held by active unpaid checkout reservations
- **Available stock** = `stock_quantity - reserved_quantity` (enforced `>= 0` by `chk_product_variants_reserved_lte_stock`)

| Event | `stock_quantity` | `reserved_quantity` | Reservation | `order_status` |
| --- | --- | --- | --- | --- |
| Checkout placed | unchanged | `+qty` | `active` (15-min TTL) | `pending` |
| Verified payment (before expiry) | `-qty` | `-qty` | `confirmed` | `confirmed` |
| Unpaid reservation expires | unchanged | `-qty` | `expired` | `cancelled` |
| Late payment (stock available) | `-qty` | unchanged | `confirmed` | `confirmed` |
| Late payment (stock unavailable) | unchanged | unchanged | remains `expired` | `manual_resolution` |

---

## 4. Order & Payment Lifecycle

`payment_status` and `order_status` are intentionally decoupled so payment reality never gets erased by fulfillment or cancellation:
- **Customer Checkout:** Order starts as `payment_status = 'pending'`, `order_status = 'pending'`.
- **Payment Verified:** Only server-verified HMAC + Razorpay payment status `captured` moves `payment_status → 'paid'`. Order moves to `'confirmed'` (or `'manual_resolution'` if expired and out of stock).
- **Admin Transitions (allowlisted in `AdminOrderService`):**
  - `pending → cancelled` (atomically releases active reservations; never modifies `payment_status`)
  - `confirmed → processing | cancelled`
  - `processing → shipped | cancelled`
  - `shipped → delivered`
  - `manual_resolution → cancelled`

---

## 5. Migration Tracking

Managed strictly via CLI (`php scripts/migrate.php [up|status]`). HTTP execution returns `403`. See **[docs/DATABASE_MIGRATIONS.md](DATABASE_MIGRATIONS.md)** for full instructions, managed-hosting notes, and pre-Step-9C backfill SQL.
