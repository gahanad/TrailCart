# TrailCart

Mobile-first travel gear e-commerce web application built with **PHP 8.2+**, **MySQL 8+**, **PDO**, **Composer**, and a lightweight **custom MVC** architecture (PSR-12, PSR-4).

> **Current Status:** Step 1 — Project foundation, database schema, initial seed data, and minimal working homepage.

## Directory Structure

```text
trailcart/
  app/
    Controllers/
      HomeController.php
    Models/
    Services/
    Repositories/
    Middleware/
    Core/
      Controller.php
      Database.php
      Router.php
    Helpers/
  config/
    app.php
    database.php
  database/
    migrations/
      001_create_initial_schema.sql
    seeds/
      001_seed_initial_data.sql
  public/
    index.php
    .htaccess
    assets/
      css/
      js/
      images/
  routes/
    web.php
  storage/
    logs/
    cache/
  tests/
    STEP1_VALIDATION.md
  .env.example
  .gitignore
  composer.json
  README.md
```

## Database Schema & Relationships

Database: `trailcart` (`InnoDB`, `utf8mb4`, `utf8mb4_unicode_ci`, `DECIMAL(10,2)` for all monetary values).

```mermaid
erDiagram
    users ||--o| carts : "has one"
    users ||--o{ orders : "places"
    products ||--o{ product_variants : "has"
    carts ||--o{ cart_items : "contains"
    product_variants ||--o{ cart_items : "added to"
    orders ||--o{ order_items : "contains"
    product_variants |o--o{ order_items : "snapshot ref"
    orders ||--o{ stock_reservations : "reserves"
    product_variants ||--o{ stock_reservations : "held by"
    orders ||--o{ payments : "paid via"
```

Standalone table: `webhook_events` (idempotency log keyed by `UNIQUE (gateway, event_id)`).

### Relationship & `ON DELETE` Rules

| Child Table | Foreign Key | Parent Table | `ON DELETE` | Reason |
| --- | --- | --- | --- | --- |
| `product_variants` | `product_id` | `products(id)` | `RESTRICT` | Prevents deleting a product that still owns SKUs. |
| `carts` | `user_id` | `users(id)` | `CASCADE` | Ephemeral cart belongs strictly to the user. |
| `cart_items` | `cart_id` | `carts(id)` | `CASCADE` | Line items are removed when a cart is deleted. |
| `cart_items` | `variant_id` | `product_variants(id)` | `CASCADE` | Cart line is removed if a variant is purged. |
| `orders` | `user_id` | `users(id)` | `RESTRICT` | Preserves order history; deactivate users via `is_active = 0`. |
| `order_items` | `order_id` | `orders(id)` | `RESTRICT` | Protects historical order line items from deletion. |
| `order_items` | `variant_id` | `product_variants(id)` | `SET NULL` | Snapshot fields (`product_name`, `sku`, `unit_price`, `line_total`) remain intact if a variant is removed. |
| `stock_reservations` | `order_id` | `orders(id)` | `RESTRICT` | Preserves reservation audit trail for orders. |
| `stock_reservations` | `variant_id` | `product_variants(id)` | `RESTRICT` | Prevents deleting a variant referenced by reservations. |
| `payments` | `order_id` | `orders(id)` | `RESTRICT` | Preserves financial payment records for orders. |

### Key Indexes (Zero Redundancy)

- `users.uq_users_email` (`email`) — uniqueness + login/lookup.
- `products.uq_products_slug` (`slug`) — uniqueness + storefront slug lookup.
- `products.idx_products_category_active` (`category`, `is_active`) — active catalog filtering.
- `product_variants.uq_product_variants_sku` (`sku`) — uniqueness + SKU lookup.
- `product_variants.idx_product_variants_product_active` (`product_id`, `is_active`) — product-to-variant joins and FK backing.
- `carts.uq_carts_user_id` (`user_id`) — one cart per user + cart lookup + FK backing.
- `cart_items.uq_cart_items_cart_variant` (`cart_id`, `variant_id`) — uniqueness + cart item lookup + FK backing.
- `orders.uq_orders_order_number` (`order_number`) — uniqueness + order lookup.
- `orders.idx_orders_user_created` (`user_id`, `created_at`, `id`) — user order history sorting + FK backing.
- `payments.idx_payments_gateway_order` (`gateway`, `gateway_order_id`) — Razorpay order lookup (non-unique to support retry attempts).
- `payments.uq_payments_gateway_payment` (`gateway`, `gateway_payment_id`) — unique payment capture lookup (multiple `NULL`s permitted).
- `stock_reservations.idx_stock_reservations_status_expires` (`status`, `expires_at`) — sweeping expired active holds.
- `webhook_events.uq_webhook_events_gateway_event` (`gateway`, `event_id`) — duplicate detection + webhook lookup.
- `webhook_events.idx_webhook_events_status_received` (`processing_status`, `received_at`) — pending/failed webhook processing.

### Stock Accounting Rule

Available stock for any variant is computed as:

```sql
stock_quantity - reserved_quantity
```

Enforced by `INT UNSIGNED` columns plus `CHECK (reserved_quantity <= stock_quantity)` in MySQL 8+.

## Local Setup

1. **Install dependencies:**
   ```bash
   composer install
   ```
2. **Create environment file:**
   Copy `.env.example` to `.env` (outside `public/`) and fill in your local MySQL credentials:
   ```bash
   cp .env.example .env
   ```
3. **Run migration and seed:**
   ```bash
   mysql -u root -p < database/migrations/001_create_initial_schema.sql
   mysql -u root -p < database/seeds/001_seed_initial_data.sql
   ```
4. **Serve locally (PHP built-in server):**
   ```bash
   php -S 127.0.0.1:8000 -t public
   ```
   Open `http://127.0.0.1:8000` — displays `Welcome to TrailCart`.
5. **Apache VirtualHost configuration:**
   Always point `DocumentRoot` to the `public/` directory (never the project root):
   ```apache
   <VirtualHost *:80>
       ServerName trailcart.local
       DocumentRoot "/path/to/trailcart/public"

       <Directory "/path/to/trailcart/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

## Security Notes

- `.env` must remain in the project root (outside `public/`) and is ignored by Git.
- Never commit `vendor/`, credentials, or Razorpay secrets.
- `config/database.php` enables `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, disables `PDO::ATTR_EMULATE_PREPARES`, and enforces `utf8mb4`.
- Seed scripts intentionally create **no** admin user or hardcoded password.
