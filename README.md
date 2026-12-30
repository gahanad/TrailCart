# TrailCart

![TrailCart CI](https://github.com/OWNER/REPO/actions/workflows/ci.yml/badge.svg)

Mobile-first travel gear e-commerce web application built with **PHP 8.2+**, **MySQL 8+**, **PDO**, **Composer**, and a lightweight **custom MVC** architecture (PSR-12, PSR-4).

> **Current Status:** Step 7 — Admin dashboard, order management with controlled status transitions, audited inventory management, and read-only reservation/payment/webhook monitoring (Steps 1–6 implemented; live Razorpay TEST-mode API calls pending `rzp_test_` keys in `.env`).

## Directory Structure

```text
trailcart/
  app/
    Controllers/
      AdminController.php
      AdminInventoryController.php
      AdminMonitoringController.php
      AdminOrderController.php
      AdminProductController.php
      AuthController.php
      CartController.php
      CheckoutController.php
      HomeController.php
      PaymentController.php
      ProductController.php
    Models/
      Cart.php
      CartItem.php
      Product.php
      ProductVariant.php
      StockReservation.php
      User.php
    Services/
      AdminInventoryService.php
      AdminOrderService.php
      AuthService.php
      CartService.php
      InventoryReservationService.php
      OrderService.php
      PaymentGatewayInterface.php
      PaymentService.php
      ProductService.php
      RazorpayGateway.php
    Repositories/
      AdminMonitoringRepository.php
      CartRepository.php
      OrderRepository.php
      PaymentRepository.php
      ProductRepository.php
      StockReservationRepository.php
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
    razorpay.php
  database/
    migrations/
      001_create_initial_schema.sql
      002_create_auth_rate_limits.sql
      003_add_checkout_snapshot_columns.sql
      004_update_reservations_and_order_statuses.sql
      005_create_admin_audit_logs.sql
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
        checkout.js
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
      admin/
        _nav.php
        dashboard.php
        inventory/index.php
        inventory/show.php
        orders/index.php
        orders/show.php
        payments/index.php
        products/
          index.php
          create.php
          edit.php
        reservations/index.php
        webhooks/index.php
      cart/index.php
      checkout/index.php
      orders/show.php
      products/index.php
      products/show.php
      home.php
  routes/
    web.php
  scripts/
    create_admin.php
    expire_reservations.php
  storage/
    logs/
    cache/
  tests/
    STEP1_VALIDATION.md
    STEP2_VALIDATION.md
    STEP3_VALIDATION.md
    STEP4_VALIDATION.md
    STEP5_VALIDATION.md
    STEP6_VALIDATION.md
    STEP7_VALIDATION.md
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

## Checkout & Razorpay TEST Mode Integration (Step 5)

### Database Migration
Run `database/migrations/003_add_checkout_snapshot_columns.sql` to add:
- Delivery address snapshot columns to `orders` (`shipping_name`, `shipping_phone`, `shipping_address_line`, `shipping_city`, `shipping_state`, `shipping_postal_code`).
- `variant_name` snapshot column to `order_items`.

All Step 1 tables (`orders`, `order_items`, `payments`, `webhook_events`) are reused without duplication.

### Environment Variables (`.env`)
```env
RAZORPAY_KEY_ID=rzp_test_...
RAZORPAY_KEY_SECRET=...
RAZORPAY_WEBHOOK_SECRET=...
```
- **Only `rzp_test_` keys are accepted.** `RazorpayGateway` strictly rejects `rzp_live_` keys.
- Only `RAZORPAY_KEY_ID` is ever sent to the browser. `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` stay strictly server-side and are never logged.

### Composer / SDK Note
An attempt to install `razorpay/razorpay` (2.9.4) via Composer failed on this Windows environment because PHP's `zip` extension is disabled and `w64devkit/unzip.EXE` cannot extract a symlink inside the 2.9.4 archive (`CLAUDE.md -> AGENTS.md`). TrailCart therefore uses a clean, zero-dependency `RazorpayGateway` implementing `PaymentGatewayInterface` directly against the official Razorpay REST API v1 (`https://api.razorpay.com/v1/`) with PHP `curl`, strict TLS verification, timeouts, and official HMAC-SHA256 verification.

### Routes

| Method | Path | Middleware | Purpose |
| --- | --- | --- | --- |
| `GET` | `/checkout` | `AuthMiddleware` | Checkout page (guests redirect to `/login`, preserving intended URL) |
| `POST` | `/api/checkout/orders` | `AuthMiddleware`, `CsrfMiddleware` | Validate shipping & cart, create pending order + snapshots, create/reuse Razorpay order |
| `POST` | `/api/payments/orders/{orderNumber}/razorpay` | `AuthMiddleware`, `CsrfMiddleware` | Reuse/create Razorpay order for unpaid order retry |
| `POST` | `/api/payments/verify` | `AuthMiddleware`, `CsrfMiddleware` | Verify HMAC-SHA256 signature & fetch payment status from Razorpay |
| `POST` | `/api/payments/failed` | `AuthMiddleware`, `CsrfMiddleware` | Record client-reported payment failure/cancellation (never marks paid) |
| `GET` | `/orders/{orderNumber}` | `AuthMiddleware` | Order confirmation & status page (owner or admin only) |
| `POST` | `/api/webhooks/razorpay` | *(Webhook signature — no CSRF)* | Idempotent raw-body HMAC-SHA256 webhook handler |

### Payment Signature Verification
- **Checkout callback:** `HMAC-SHA256(razorpay_order_id + "|" + razorpay_payment_id, RAZORPAY_KEY_SECRET)` compared with `hash_equals()`.
- Before marking an order `paid`/`confirmed`, `PaymentService` confirms:
  1. The `razorpay_order_id` matches this TrailCart order's payment row.
  2. The `razorpay_payment_id` is not associated with any other TrailCart order (`UNIQUE(gateway, gateway_payment_id)` + pre-check).
  3. Server-side `GET /v1/payments/{id}` confirms matching `order_id`, exact paise `amount`, `currency === 'INR'`, and `status === 'captured'`.
- On verified `captured` payment, the user's DB cart is cleared. Stock is **not** reserved or decremented in Step 5.

### Webhook Setup & Local Testing
1. Configure a TEST-mode webhook in the Razorpay Dashboard pointing to `<your-https-tunnel>/api/webhooks/razorpay` (e.g., via `ngrok` or Cloudflare Tunnel during local testing).
2. Enable events: `payment.authorized`, `payment.captured`, `payment.failed`, `order.paid`.
3. Copy the webhook signing secret into `RAZORPAY_WEBHOOK_SECRET` in `trailcart/.env`.
4. `PaymentService::handleWebhook()` verifies `X-Razorpay-Signature` against the exact raw request body, persists `(gateway, event_id)` in `webhook_events` (`UNIQUE`), ignores duplicate deliveries safely, and never downgrades an already-`paid` order.

### Security Considerations
- Never trust browser-supplied prices, totals, payment status, or order ownership.
- `AuthMiddleware` + `AuthController` validate intended redirect paths (internal `/...` only, rejecting `//...`) to prevent open redirects.
- CSP allows `https://checkout.razorpay.com`, `https://api.razorpay.com`, and `https://lumberjack.razorpay.com` for Razorpay Checkout modal & requests.

## Inventory Reservation, Concurrency & Auto-Expiry (Step 6)

### Inventory Model (`product_variants`)
No duplicate stock columns were introduced:
- `stock_quantity` — **physical stock** on hand.
- `reserved_quantity` — **reserved stock** held by active unpaid checkout orders.
- **Available stock** = `stock_quantity - reserved_quantity` (enforced `>= 0` by MySQL `CHECK (reserved_quantity <= stock_quantity)`).

### Reservation Lifecycle (`stock_reservations`)
Migration `004_update_reservations_and_order_statuses.sql` evolves `status` to `('active', 'confirmed', 'released', 'expired')`, adds `reserved_at`, `released_at`, `confirmed_at`, adds `UNIQUE (order_id, variant_id)`, and adds `'manual_resolution'` to `orders.order_status`.

| Event | `stock_quantity` | `reserved_quantity` | Reservation Status | Order Status |
| --- | --- | --- | --- | --- |
| Checkout submitted | unchanged | `+qty` | `active` (expires in 15 min) | `pending` |
| Verified payment (before expiry) | `-qty` | `-qty` | `confirmed` (`confirmed_at`) | `confirmed` |
| Unpaid reservation expired | unchanged | `-qty` | `expired` (`released_at`) | `cancelled` |
| Late payment (stock available) | `-qty` | unchanged | `confirmed` (`confirmed_at`) | `confirmed` |
| Late payment (stock unavailable) | unchanged | unchanged | remains `expired` | `manual_resolution` |

### Concurrency & Deadlock Strategy
- `OrderService::createPendingOrderFromCart()` locks all involved `product_variants` rows in **strict ascending ID order** using `SELECT ... FOR UPDATE`, validates active status and available stock, creates order/items/reservations, increments `reserved_quantity`, and commits **before** calling Razorpay.
- **No database locks or transactions are held during external Razorpay HTTP requests.**
- Both `PaymentService::verifyCheckoutCallback()` and `PaymentService::handleWebhook()` call the shared `InventoryReservationService::confirmForPaidOrder()` method so confirmation runs exactly once.
- `InventoryReservationService::runWithDeadlockRetry()` retries transient MySQL deadlock (`1213`) and lock wait timeout (`1205`) errors up to 3 times with jittered backoff.

### Expiry CLI Command
```powershell
C:\xampp\php\php.exe scripts/expire_reservations.php
```
- CLI-only (`403` if invoked over HTTP).
- Uses per-order transactions and `SELECT ... FOR UPDATE SKIP LOCKED` so concurrent workers never double-release the same reservation.
- Skips already-confirmed reservations and orders with verified captured/authorized payments.
- Logs sanitized summary lines to `storage/logs/app.log` (zero secrets).
- Schedule via Windows Task Scheduler (every 1–5 minutes) or cron (`* * * * * php /path/to/scripts/expire_reservations.php`).

### Late-Payment Policy
When a verified successful payment arrives after a reservation expires:
1. Lock order, reservation, and variant rows (ascending ID order).
2. If sufficient unreserved stock exists for **every** line item, safely reacquire and deduct physical stock, mark reservations `confirmed`, and confirm the order.
3. Otherwise, **never** decrement stock below zero or steal another customer's active hold: preserve the captured payment (`payments.status = 'captured'`, `signature_verified = 1`), set `orders.payment_status = 'paid'`, and set `orders.order_status = 'manual_resolution'` for manual fulfillment or refund.

## Admin Order Management & Monitoring (Step 7)

### Database Migration (`005_create_admin_audit_logs.sql`)
- `inventory_adjustments` — records `variant_id`, `admin_user_id`, `old_quantity`, `new_quantity`, `reason`, and `created_at`.
- `order_status_history` — records `order_id`, `changed_by_user_id`, `old_status`, `new_status`, `note`, and `created_at`.

### Admin Routes
Every route below enforces `AuthMiddleware` + `AdminMiddleware` (guests → `302 /login`, customers → `403`). Every `POST` route also enforces `CsrfMiddleware` (`419`).

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/admin` | Operational dashboard with 3 aggregate SQL queries (orders, payments, reservations) |
| `GET` | `/admin/orders` | Paginated order list with filters (`order_number`, `order_status`, `payment_status`, `date_from`, `date_to`) |
| `GET` | `/admin/orders/{id}` | Order detail with read-only historical item snapshots, delivery snapshot, payments, reservations & status audit log |
| `POST` | `/admin/orders/{id}/status` | Controlled workflow transition (logged in `order_status_history`; never edits `payment_status`) |
| `GET` | `/admin/inventory` | All variants showing physical, reserved & MySQL-computed available stock |
| `GET` | `/admin/inventory/{variantId}` | Variant detail with reservation history & adjustment audit log |
| `POST` | `/admin/inventory/{variantId}/adjust` | Locked physical stock adjustment (`>= reserved_quantity`), audited in `inventory_adjustments` |
| `GET` | `/admin/reservations` | Read-only reservation monitor filtered by `active`, `confirmed`, `released`, `expired` |
| `GET` | `/admin/payments` | Read-only payment monitor filtered by status (no secrets, no manual paid button) |
| `GET` | `/admin/webhooks` | Read-only webhook monitor filtered by status & `event_type` (no secrets, no unsafe replay) |

### Controlled Transitions & Security Restrictions
- Permitted admin transitions: `pending → cancelled` (releases active reservations atomically), `confirmed → processing | cancelled`, `processing → shipped | cancelled`, `shipped → delivered`, `manual_resolution → cancelled`.
- Admins **cannot** manually mark payments `paid`, bypass signature verification, confirm unpaid orders, edit historical `order_items` snapshots, edit `reserved_quantity`, or replay unsigned webhook payloads.

## Analytics, SEO & Performance Optimization (Step 8)

### Google Analytics 4 (Optional)

Add an optional Measurement ID to `.env` (or OS environment):

```env
GA4_MEASUREMENT_ID=G-XXXXXXXXXX
```

#### Where to Obtain a GA4 Measurement ID
1. Open [Google Analytics](https://analytics.google.com/) and select or create a **GA4 Property**.
2. Go to **Admin → Data Streams → Web** and create/select your TrailCart web stream.
3. Copy the **Measurement ID** (`G-` followed by alphanumeric characters).
4. Paste it into `.env` as `GA4_MEASUREMENT_ID=G-...` (never commit real IDs or secrets).

#### Behaviour When Disabled
- If `GA4_MEASUREMENT_ID` is empty or fails validation (`/^G-[A-Z0-9]{4,20}$/`), TrailCart does **not** load `gtag.js` or `analytics.js`, does **not** expand CSP with Google Analytics origins, and emits zero JavaScript errors.
- Checkout, cart, orders, and storefront browsing continue normally.

#### Implemented Ecommerce Events (`INR`)

| Event | Trigger | Source of Truth |
| --- | --- | --- |
| `view_item` | `GET /products/{slug}` | Database product & default active variant (`sku`, `price`, `currency: INR`) |
| `add_to_cart` | After HTTP `200 { ok: true }` from `POST /api/cart/items` | Server-returned `added_item` payload from MySQL (client prices ignored) |
| `begin_checkout` | `GET /checkout` with non-empty cart | Server-side `CartService::getCart()` |
| `purchase` | First `GET /orders/{orderNumber}` by order **owner** when `payment_status = 'paid'` | Historical `orders` / `order_items` snapshots |

#### Purchase Event Idempotency
Migration `database/migrations/006_add_ga4_purchase_tracking.sql` adds `ga4_purchase_sent_at DATETIME NULL` to `orders`.
`OrderRepository::claimPurchaseAnalyticsEvent()` performs an atomic conditional update:

```sql
UPDATE orders
SET ga4_purchase_sent_at = NOW()
WHERE id = :id
  AND user_id = :user_id
  AND payment_status = 'paid'
  AND ga4_purchase_sent_at IS NULL
LIMIT 1
```

- Only runs when **GA4 is enabled**, `payment_status === 'paid'`, and the authenticated viewer **owns** the order (admin views do not consume the customer's event).
- Page refreshes return `rowCount() === 0` and never duplicate the event.
- Concurrent requests serialize on the InnoDB row lock: strictly one request wins (`rowCount() === 1`).
- Unverified/pending/failed orders and browser callbacks alone can never emit `purchase`.

### SEO Implementation
- `app/Services/SeoService.php` generates dynamic `<title>`, `<meta name="description">`, and clean `<link rel="canonical">` tags rooted at `APP_URL`.
- Fail-safe `<meta name="robots">` defaults to `noindex, nofollow` in `public/views/layouts/main.php`. Public storefront routes (`/`, `/products`, `/products/{slug}`) explicitly opt in to `index, follow`. Auth, cart, checkout, orders, admin, and 404 pages remain `noindex, nofollow`.
- Dynamic `GET /sitemap.xml` (`SeoController::sitemap()`) outputs valid XML containing `/`, `/products`, and active products only (with `<lastmod>`), excluding inactive products and admin/auth/cart/checkout/order/API routes.
- Static `public/robots.txt` allows `/` and `/products`, disallows private/admin/API paths, and points to `/sitemap.xml`.

### Product JSON-LD Structured Data
- `SeoService::buildProductJsonLd()` emits Schema.org `Product` + `Offer` JSON-LD on product detail pages from real MySQL records (`@context`, `@type`, `name`, `description`, `image`, `url`, `category`, `sku`, `offers` with `priceCurrency: "INR"`, `price`, `availability`).
- Never fabricates `brand`, `aggregateRating`, or `review`. Omits empty optional fields safely.
- Uses `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE` to prevent `</script>` XSS breakouts.

### Image Optimization & Performance
- All product SVGs in `public/assets/images/` (`600×450` viewBox) render with explicit `width="600" height="450"`, `decoding="async"`, and descriptive `alt` text to minimize CLS and improve accessibility.
- Primary product detail image (`products/show.php`) and first above-the-fold catalogue card (`products/index.php`) use `loading="eager" fetchpriority="high"`; below-the-fold cards, cart, and checkout thumbnails use `loading="lazy"`.
- `app/Services/MediaService.php` checks for sibling `.webp` files for local `.png`/`.jpg`/`.jpeg` assets and renders `<picture><source type="image/webp">` automatically while preserving original fallbacks. Existing SVG assets are untouched.
- Feature JavaScript (`auth.js`, `products.js`, `cart.js`, `checkout.js`) is now loaded **per page** via `$pageScripts` instead of globally on every route.

#### Local WebP Conversion Workflow (No Server Conversion Tools Required)
This Windows PHP environment does not have `gd`, `imagick`, `cwebp`, `magick`, or `ffmpeg` installed. To optimize raster photos (such as `public/assets/images/miltonBottle.png`) to WebP for free:
- **Browser (zero install):** Upload the PNG/JPEG to [Squoosh](https://squoosh.app/), select **WebP** (quality ~80), and save the sibling `.webp` file next to the original (e.g. `miltonBottle.webp`). TrailCart's `MediaService::webpAlternative()` will automatically serve it via `<picture>` with the PNG/JPEG as fallback.
- **CLI (optional):** Install Google's official `libwebp` (`cwebp`) and run:
  ```powershell
  cwebp -q 80 public/assets/images/photo.png -o public/assets/images/photo.webp
  ```

### Running Step 8 Tests
```powershell
C:\xampp\php\php.exe -l config/analytics.php
C:\xampp\php\php.exe "<scratch>/test_step8.php"
```
> **Note:** Real Razorpay TEST mode credentials and live GA4 Measurement IDs are not configured in this environment. Step 8 automated tests verify GA4 using a test Measurement ID (`G-TEST123456`) and inspect rendered `<script data-ga4-event>` payloads and `dataLayer` integration code; purchase idempotency is verified using controlled `paid` database fixtures and parallel MySQL processes.

### Known Limitations (Step 8)
- Live GA4 DebugView ingestion has not been verified because no real `GA4_MEASUREMENT_ID` is configured.
- Real Razorpay payment callbacks/webhooks remain unverified because `RAZORPAY_*` keys are empty.
- No server-side image resizing/WebP encoding pipeline is enabled locally (`gd`/`imagick`/`cwebp` absent).
- Tailwind CSS continues to load from CDN (`cdn.tailwindcss.com`); production builds should compile a purged stylesheet in a future deployment step.
- Step 8 does not include CI/CD or production deployment configuration.

## Continuous Integration (Step 9A)

TrailCart uses **GitHub Actions** ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) for hosting-independent Continuous Integration (CI). Production deployment (CD) is intentionally excluded from this step.

Replace `OWNER/REPO` in the badge URL at the top of this README with your GitHub repository path:

```markdown
![TrailCart CI](https://github.com/OWNER/REPO/actions/workflows/ci.yml/badge.svg)
```

### When CI Runs
- **Push** to `main` and any feature branch (`'**'`).
- **Pull request** targeting `main`.

### What CI Validates
1. **PHP 8.2** with `pdo`, `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`, `bcmath`, `ctype`, `xml`, `dom`, and `simplexml`.
2. **Node.js 20** for ES6+ JavaScript syntax checking (`node --check public/assets/js/*.js`).
3. **Composer** strict validation (`composer validate --strict`), cached dependency install, and optimized autoloader (`composer dump-autoload --optimize`).
4. **PHP syntax lint** across all non-vendor `.php` files (`php -l`).
5. **Disposable MySQL 8.0 service** (`trailcart_test`) initialized from scratch using migrations `001`–`006` and `001_seed_initial_data.sql` via `tests/integration/setup_test_db.php`.
6. **Full integration test suites (Steps 2–8)** executed sequentially against `trailcart_test`.

### Running Tests Locally Against an Isolated Database
Always use an isolated database name (`trailcart_test`) so your local `trailcart` database is never modified. Set the `DB_*` environment variables (or configure your shell) and run:

```bash
DB_DATABASE=trailcart_test php tests/integration/setup_test_db.php
DB_DATABASE=trailcart_test php tests/integration/test_step2.php
DB_DATABASE=trailcart_test php tests/integration/test_step3.php
DB_DATABASE=trailcart_test php tests/integration/test_step4.php
DB_DATABASE=trailcart_test php tests/integration/test_step5.php
DB_DATABASE=trailcart_test php tests/integration/test_step6.php
DB_DATABASE=trailcart_test php tests/integration/test_step7.php
DB_DATABASE=trailcart_test php tests/integration/test_step8.php
```

> `tests/integration/setup_test_db.php` refuses to run against `trailcart` as a safety guard. Production SQL files and `config/database.php` are left unmodified; `tests/integration/ci_router.php` and `env_prepend.php` ensure OS environment variables override local `.env` cleanly during test runs.
