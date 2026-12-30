# TrailCart

Mobile-first travel gear e-commerce web application built with **PHP 8.2+**, **MySQL 8+**, **PDO**, **Composer**, and a lightweight **custom MVC** architecture (PSR-12, PSR-4).

> **Current Status:** Step 4 — Shopping cart with guest session persistence, authenticated MySQL persistence, login merge, CSRF-protected JSON APIs, and safe DOM rendering (Steps 1–3 completed and validated).

## Directory Structure

```text
trailcart/
  app/
    Controllers/
      AdminController.php
      AdminProductController.php
      AuthController.php
      CartController.php
      HomeController.php
      ProductController.php
    Models/
      Cart.php
      CartItem.php
      Product.php
      ProductVariant.php
      User.php
    Services/
      AuthService.php
      CartService.php
      ProductService.php
    Repositories/
      CartRepository.php
      ProductRepository.php
    Middleware/
      AdminMiddleware.php
      AuthMiddleware.php
      CsrfMiddleware.php
    Core/
      Controller.php
      Csrf.php
      Database.php
      Router.php
      Session.php
    Helpers/
      auth.php
  config/
    app.php
    database.php
  database/
    migrations/
      001_create_initial_schema.sql
      002_create_auth_rate_limits.sql
    seeds/
      001_seed_initial_data.sql
  public/
    index.php
    .htaccess
    assets/
      css/
      js/
        auth.js
        cart.js
        products.js
      images/
        insulated-travel-bottle.svg
        portable-camping-lantern.svg
        product-placeholder.svg
        trekking-backpack.svg
    views/
      layouts/main.php
      auth/login.php
      auth/register.php
      admin/dashboard.php
      admin/products/
        index.php
        create.php
        edit.php
      cart/index.php
      products/index.php
      products/show.php
      home.php
  routes/
    web.php
  scripts/
    create_admin.php
  storage/
    logs/
    cache/
  tests/
    STEP1_VALIDATION.md
    STEP2_VALIDATION.md
    STEP3_VALIDATION.md
    STEP4_VALIDATION.md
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
3. **Run migrations and seed:**
   ```bash
   mysql -u root -p < database/migrations/001_create_initial_schema.sql
   mysql -u root -p < database/migrations/002_create_auth_rate_limits.sql
   mysql -u root -p < database/seeds/001_seed_initial_data.sql
   ```
4. **Create an administrator account (CLI only):**
   ```bash
   php scripts/create_admin.php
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

## Authentication & Authorization (Step 2)

### Routes

| Method | Path | Middleware | Purpose |
| --- | --- | --- | --- |
| `GET` | `/` | — | TrailCart homepage |
| `GET` | `/register` | — | Customer registration form |
| `POST` | `/register` | `CsrfMiddleware` | Create customer account (always assigns `role = 'customer'`) |
| `GET` | `/login` | — | Sign-in form |
| `POST` | `/login` | `CsrfMiddleware` | Authenticate user, regenerate session ID, enforce rate limit |
| `POST` | `/logout` | `CsrfMiddleware` | Destroy session, expire cookie, redirect to `/` (`GET /logout` is rejected) |
| `GET` | `/admin` | `AuthMiddleware`, `AdminMiddleware` | Admin dashboard (`302` to `/login` for guests, `403` for customers, `200` for admins) |

### Architecture

- **Controller layer:** `AuthController`, `AdminController`, and `HomeController` stay thin, delegating validation and credential logic to services.
- **Service layer:** `AuthService` owns registration rules, password hashing/verification, timing-safe dummy checks, rate limiting, and session updates.
- **Model / data layer:** `User` executes all user queries via PDO prepared statements.
- **Views:** Server-rendered PHP templates in `public/views/` with a `TRAILCART_VIEW` constant guard and Apache `RewriteRule ^views(/|$) - [F,L]` blocking direct HTTP access.

### Registration Flow
- Fields: full name (`2–100` chars), valid unique email, password (`>= 8` chars), confirm password.
- Hashes passwords with `password_hash($password, PASSWORD_DEFAULT)`.
- Strictly assigns `role = 'customer'` server-side (browser-submitted roles are ignored).
- Escapes all rendered values with `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).

### Login Flow & Rate Limiting
- Normalizes email (`strtolower(trim(...))`), looks up user with a prepared statement, verifies password with `password_verify()`, and confirms `is_active = 1`.
- Performs a dummy `password_verify()` when an email does not exist to reduce timing-based account enumeration.
- Returns identical generic errors (`Invalid email or password.`) for unknown emails, wrong passwords, and inactive accounts.
- Tracks attempts in `login_attempts` (indexed by `(email, ip_address, successful, attempted_at)`):
  - Maximum **5 failed attempts** within **15 minutes** per `(email, ip_address)`.
  - Further attempts return HTTP `429` with a generic lockout message.
  - Successful authentication deletes prior failed attempts for that `(email, ip_address)` and logs a `successful = 1` row.

### Session Management
- Managed by `app/Core/Session.php`:
  - Cookie name: `trailcart_session`.
  - `session.use_strict_mode = 1`, `session.use_only_cookies = 1`, `HttpOnly`, `SameSite=Lax`.
  - `Secure` flag enabled automatically over HTTPS (port 443 / `HTTPS` server flag).
  - 2-hour idle timeout (`7200` seconds).
  - Calls `session_regenerate_id(true)` and rotates CSRF token upon login.
  - Stores only `id`, `name`, `email`, and `role` in `$_SESSION['user']` (never passwords).

### CSRF Protection
- `app/Core/Csrf.php` generates 32-byte tokens via `random_bytes()` and validates with `hash_equals()`.
- `CsrfMiddleware` protects `POST /register`, `POST /login`, and `POST /logout`, returning HTTP `419` when a token is missing or invalid.
- Future payment webhook endpoints will use gateway signature verification rather than CSRF middleware.

### Admin Account Creation (CLI Only)
- No public admin registration route exists.
- Run `php scripts/create_admin.php` from a terminal; it checks `PHP_SAPI === 'cli'` (returns HTTP `403` otherwise), prompts for name, email, and masked password (PowerShell `Read-Host -AsSecureString` on Windows, `stty -echo` on Unix), hashes with `password_hash()`, rejects duplicates, and inserts `role = 'admin'`.

### Security Headers
Sent from `public/index.php`: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, and `Content-Security-Policy` (with `X-Powered-By` removed; `img-src 'self' data: https:;` supports local SVG assets and validated admin image URLs).

## Product Catalogue & Admin Management (Step 3)

### Routes

| Method | Path | Middleware | Purpose |
| --- | --- | --- | --- |
| `GET` | `/` | — | Hero storefront with featured travel gear and Shop Now CTA |
| `GET` | `/products` | — | Paginated active product listing (`?page=N`, 9 per page) |
| `GET` | `/products/{slug}` | — | Product detail page with interactive variant selector (`404` if missing/inactive) |
| `GET` | `/admin/products` | `AuthMiddleware`, `AdminMiddleware` | Admin list of active & inactive products |
| `GET` | `/admin/products/create` | `AuthMiddleware`, `AdminMiddleware` | Admin create product form |
| `POST` | `/admin/products` | `AuthMiddleware`, `AdminMiddleware`, `CsrfMiddleware` | Validate and store new product |
| `GET` | `/admin/products/{id}/edit` | `AuthMiddleware`, `AdminMiddleware` | Admin edit product form |
| `POST` | `/admin/products/{id}/update` | `AuthMiddleware`, `AdminMiddleware`, `CsrfMiddleware` | Validate and update product (including active/inactive status) |
| `POST` | `/admin/products/{id}/delete` | `AuthMiddleware`, `AdminMiddleware`, `CsrfMiddleware` | Safe deactivation (`is_active = 0`) to preserve historical orders |

### Architecture

- **Dynamic routing:** `app/Core/Router.php` checks static routes first (`O(1)` lookup), then matches parameter routes (`{slug}`, `{id}`) compiled to safe regexes and passes captured segments into controller methods.
- **Entities:** `Product` and `ProductVariant` expose `displayPrice()`, `shortDescription()`, `imageUrl()`, `availableStock()` (`stock_quantity - reserved_quantity`), and `isInStock()`.
- **Repository (`ProductRepository`):** Keeps all SQL out of controllers, uses PDO prepared statements exclusively, and avoids N+1 queries:
  - `getAllActiveProducts()` — single `LEFT JOIN` with `GROUP BY p.id`, returning `starting_price`, `total_available_stock`, and `variant_count`.
  - `getProductBySlug()` — `uq_products_slug` `const` lookup filtered by `is_active = 1`.
  - `getVariantsByProductId()` — `idx_product_variants_product_active` `ref` lookup ordered by price.
  - `getActiveProductsWithVariants()` — 2 queries total (`products` + batched `WHERE product_id IN (...)`).
- **Service (`ProductService`):** Handles pagination bounds, slug validation (`/^[a-z0-9]+(?:-[a-z0-9]+)*$/`), decimal price validation (`/^\d{1,8}(?:\.\d{1,2})?$/`), safe image URL validation (`/assets/...` or `http(s)://` only), duplicate slug checks, and soft deactivation.
- **Variant selector (`public/assets/js/products.js`):** ES6+ DOM updates using `data-*` attributes and `textContent` / `createElement` (no `innerHTML`), updating displayed price, SKU, stock status, specifications, and the disabled Step 4 Add to Cart placeholder. Authoritative pricing is always pulled from MySQL.

### Admin Product Management
- Protected by `AuthMiddleware` + `AdminMiddleware` (guests → `302 /login`, customers → `403`).
- All state-changing POST routes require `CsrfMiddleware` (`419` on failure).
- Deactivation (`POST /admin/products/{id}/delete`) sets `is_active = 0` so products, variants, and historical `order_items` snapshots are never destroyed. Products can be reactivated from the edit form.

## Shopping Cart (Step 4)

### Persistence Strategy
- **Guests:** Stored in `$_SESSION['guest_cart']` strictly as `[variantId => quantity]`.
- **Authenticated users:** Stored in existing MySQL tables `carts` (1 per user) and `cart_items` (`UNIQUE(cart_id, variant_id)`), strictly storing `(cart_id, variant_id, quantity)`.
- **On login:** `AuthController::login()` merges any guest session cart items into the user's MySQL cart via `CartService::mergeGuestCartIntoUser()`, capping merged quantities at available stock and skipping inactive products/variants.
- **No authoritative prices, names, SKUs, or totals are ever stored in sessions or trusted from the browser.**

### Exact Monetary Calculations
`CartService` converts MySQL `DECIMAL(10,2)` strings to exact **integer minor units (paise)** (`CartService::decimalToPaise()`), computes line subtotals and totals with integer arithmetic, and formats back to exact decimal strings (`CartItem::formatDecimal()`) and INR display strings (`CartItem::formatInr()`).

### Routes & JSON API Endpoints

| Method | Path | Middleware | Purpose |
| --- | --- | --- | --- |
| `GET` | `/cart` | — | Shopping cart HTML page |
| `GET` | `/api/cart` | — | Fetch hydrated cart JSON |
| `POST` | `/api/cart/items` | `CsrfMiddleware` | Add product variant (`variant_id`, `quantity`) |
| `PATCH` | `/api/cart/items/{variantId}` | `CsrfMiddleware` | Update variant quantity (`quantity`) |
| `DELETE` | `/api/cart/items/{variantId}` | `CsrfMiddleware` | Remove a single variant item |
| `DELETE` | `/api/cart` | `CsrfMiddleware` | Clear all items from cart |

#### Example Request — Add Item (`POST /api/cart/items`)
Headers: `Content-Type: application/json`, `Accept: application/json`, `X-CSRF-TOKEN: <token>`
```json
{
  "variant_id": 1,
  "quantity": 2
}
```

#### Example Response (`200 OK`)
```json
{
  "ok": true,
  "message": "Added to your cart.",
  "cart": {
    "currency": "INR",
    "item_count": 2,
    "distinct_count": 1,
    "subtotal": "6998.00",
    "subtotal_formatted": "₹6,998.00",
    "total": "6998.00",
    "total_formatted": "₹6,998.00",
    "has_issues": false,
    "warnings": [],
    "items": [
      {
        "variant_id": 1,
        "product_id": 1,
        "product_name": "Trekking Backpack",
        "product_slug": "trekking-backpack",
        "category": "Backpacks",
        "variant_name": "40L - Olive Green",
        "sku": "TC-BP-40L-OLV",
        "image_url": "/assets/images/trekking-backpack.svg",
        "quantity": 2,
        "unit_price": "3499.00",
        "unit_price_formatted": "₹3,499.00",
        "line_total": "6998.00",
        "line_total_formatted": "₹6,998.00",
        "available_stock": 25,
        "is_available": true,
        "stock_issue": null
      }
    ]
  }
}
```

#### Example Error (`409 Conflict` / `419` / `422`)
```json
{
  "ok": false,
  "error": "Only 14 unit(s) are currently available in stock."
}
```

### Security Measures
- `Router` extended with `PATCH` and `DELETE` without affecting existing routes.
- `CsrfMiddleware` validates `X-CSRF-TOKEN` (or `_csrf_token`) on `POST`, `PATCH`, and `DELETE`, returning **JSON HTTP `419`** for `/api/*` requests.
- `CartService` rejects non-integer, zero, negative, or excessive (`> 99`) quantities, inactive products/variants, and stock overflows; ignores all client-supplied price/name/subtotal/total fields.
- `CartRepository` uses PDO prepared statements and a single batched `JOIN` query (`getVariantsWithProductsByIds()`) with no N+1 queries.
- `products.js` and `cart.js` render server data strictly with `document.createElement` and `textContent` (zero `innerHTML`), disable buttons during pending requests, and handle malformed JSON/network errors gracefully.

### Local Cart Testing
```powershell
cd d:\GAHANA\Projects\E-commerce_website_Gaamie\trailcart
C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
```
Visit `http://localhost:8000/products`, open any product, pick a variant and quantity, click **Add to Cart**, then visit `http://localhost:8000/cart` to test quantity updates, item removal, page refresh persistence, and Clear Cart.
