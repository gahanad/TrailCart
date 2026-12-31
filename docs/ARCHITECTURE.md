# TrailCart — Architecture Documentation

TrailCart is a lightweight, framework-free **PHP 8.2+ custom MVC** e-commerce web application backed by **MySQL 8.0+ (InnoDB)**. Responsibilities are separated cleanly across HTTP routing, middleware guards, controllers, services, repositories, models, and escaped PHP views.

---

## 1. Layered MVC Architecture

```mermaid
flowchart TD
    Client["Browser / Webhook Client"] --> Front["public/index.php (Front Controller)"]
    Front --> Boot["Env, ErrorHandler, HTTPS/HSTS, CSP, Session"]
    Boot --> Router["app/Core/Router.php"]
    Router --> MW["Middleware (Auth / Admin / CSRF)"]
    MW --> Ctrl["Controllers (app/Controllers/*)"]
    Ctrl --> Svc["Services (Business Rules & Transactions)"]
    Svc --> Repo["Repositories (PDO Prepared Statements)"]
    Repo --> DB[("MySQL 8.0 InnoDB")]
    Svc --> Rzp["RazorpayGateway (REST API v1 via cURL)"]
    Ctrl --> View["PHP Views / JSON Responses"]
    View --> Client
```

### Layer Responsibilities

| Layer | Directory | Responsibility |
| --- | --- | --- |
| Front Controller | `public/index.php` | Loads Composer autoloader & `Env`, registers `ErrorHandler`, enforces opt-in `FORCE_HTTPS`, emits security headers/CSP, starts session, dispatches router |
| Routing | `app/Core/Router.php`, `routes/web.php` | Registers `GET`, `POST`, `PATCH`, `DELETE` routes with `{param}` placeholders and per-route middleware chains; handles `404` |
| Middleware | `app/Middleware/*` | `AuthMiddleware` (session guard + internal intended-URL redirect), `AdminMiddleware` (`403` for non-admins), `CsrfMiddleware` (`419` HTML or JSON on `/api/*`) |
| Controllers | `app/Controllers/*` | Thin HTTP adapters: parse/validate request inputs, invoke services/repositories, select view or JSON response, supply SEO/GA4 metadata & `$pageScripts` |
| Services | `app/Services/*` | Business logic, integer-paise arithmetic, DB transactions, locking/deadlock retries, HMAC verification, GA4/SEO/WebP helpers |
| Repositories | `app/Repositories/*` | Exclusive home of SQL queries using PDO prepared statements (zero raw SQL in controllers or views) |
| Models | `app/Models/*` | Typed domain value objects (`Product`, `ProductVariant`, `Cart`, `CartItem`, `StockReservation`) and `User` data gateway |
| Core Utilities | `app/Core/*` | `Controller`, `Database`, `Session`, `Csrf`, `Env`, `ErrorHandler`, `MigrationRunner` |
| Helpers | `app/Helpers/auth.php` | Autoloaded view/auth helpers: `e()`, `auth_user()`, `auth_check()`, `is_admin()`, `csrf_token()`, `csrf_field()`, `cart_badge_count()` |
| Views & Assets | `public/views/*`, `public/assets/*` | Semantic HTML5 + locally built Tailwind CSS v3 + ES6+ Fetch scripts (strictly `createElement`/`textContent`, zero `innerHTML`) |

---

## 2. Request Lifecycle

1. **Apache (`public/.htaccess`)** blocks dotfiles, `/views/`, directory listing, and sensitive extensions; serves existing static assets directly; rewrites all other paths to `public/index.php`.
   - Under PHP's built-in dev server (`PHP_SAPI === 'cli-server'`), `public/index.php` performs an equivalent safe static-file passthrough (`return false;`).
2. **`public/index.php`** executes:
   - `Env::load($basePath)` (OS `getenv()` > `$_ENV` > `$_SERVER` > default)
   - `ErrorHandler::register($debugMode, ...)` (private secret-redacted logging + generic HTTP `500` view/JSON when `APP_DEBUG=false`)
   - `Session::isHttps($trustedProxies)` → optional `FORCE_HTTPS` redirect (`301`/`308`, Host-header validated)
   - Security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS over confirmed HTTPS, strict CSP)
   - `Session::start()` (`trailcart_session`, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `Secure` when HTTPS)
3. **`Router::dispatch($method, $requestUri)`** matches route pattern, runs middleware sequentially (short-circuiting on `false`), invokes controller action with extracted URL params, or returns `404`.

---

## 3. Core Flows

### A. Authentication, Rate Limiting & Cart Merge
- **Registration (`POST /register`):** Validates name, email, password (min 8 chars), confirmation; checks duplicate email; hashes via `password_hash(..., PASSWORD_DEFAULT)`; hardcodes `role = 'customer'` server-side.
- **Login (`POST /login`):** `AuthService` checks `login_attempts` (max **5 failures / 15 min** per email + IP → `429`), runs dummy hash verification when email is missing to dampen timing enumeration, checks `is_active`, calls `Session::regenerate()`, stores minimal session user array (never password), clears prior failures, merges guest session cart into DB cart (`CartService::mergeGuestCartIntoUser()`), and redirects to validated internal `intended_url` or role home.
- **Logout (`POST /logout`):** Protected by `CsrfMiddleware`; clears `$_SESSION`, expires cookie, calls `session_destroy()`.
- **Admin bootstrap:** Public admin registration does not exist; `scripts/create_admin.php` runs CLI-only (`403` over HTTP).

### B. Shopping Cart Flow
- **Guests:** Variant IDs and quantities stored in `$_SESSION['guest_cart']` (never prices or totals).
- **Authenticated users:** Persisted in MySQL `carts` + `cart_items` (`UNIQUE(cart_id, variant_id)`).
- Every `GET /api/cart`, `POST /api/cart/items`, `PATCH /api/cart/items/{variantId}`, and `DELETE /api/cart*` call re-reads live variant/product rows from MySQL in a single batched `JOIN` query (`CartRepository::getVariantsWithProductsByIds()`), validates active status and available stock, and computes all totals using **exact integer-paise arithmetic**.
- On `POST /api/cart/items` success, `CartController::addItem()` returns an authoritative `added_item` object consumed by `products.js` for optional GA4 `add_to_cart` tracking.

### C. Checkout, Razorpay Payment & Webhook Flow

```mermaid
sequenceDiagram
    actor User as Customer Browser
    participant App as TrailCart Server
    participant DB as MySQL 8 (InnoDB)
    participant Rzp as Razorpay API v1

    User->>App: POST /api/checkout/orders (shipping + CSRF)
    App->>DB: BEGIN -> SELECT ... FOR UPDATE (asc variant IDs)
    DB-->>App: Locked variants (active & stock verified)
    App->>DB: Insert order + order_items snapshots + stock_reservations (active, +15m)
    App->>DB: Increment reserved_quantity -> COMMIT (locks released!)
    App->>Rzp: POST /v1/orders (authoritative amount in paise, INR)
    Rzp-->>App: razorpay_order_id
    App->>DB: Insert payments row (status=created)
    App-->>User: public key_id + razorpay_order_id + amount

    Note over User,Rzp: Customer completes Razorpay Checkout modal

    User->>App: POST /api/payments/verify (order_id, payment_id, signature + CSRF)
    App->>App: Verify HMAC-SHA256 via hash_equals()
    App->>Rzp: GET /v1/payments/{id}
    Rzp-->>App: status=captured, amount, currency=INR, order_id
    App->>DB: BEGIN -> confirmForPaidOrder() -> deduct stock & reserved, confirm order, clear cart -> COMMIT

    Rzp->>App: POST /api/webhooks/razorpay (raw JSON + X-Razorpay-Signature, no CSRF)
    App->>App: Verify raw-body HMAC-SHA256 with webhook secret
    App->>DB: Insert webhook_events (UNIQUE gateway + event_id) -> confirmForPaidOrder() if not paid
    App-->>Rzp: HTTP 200 OK (idempotent)
```

Key architectural guarantees:
- **No DB locks during network calls:** Reservation transaction commits **before** calling Razorpay HTTP APIs.
- **Shared confirmation logic:** Both checkout callback verification and webhooks call `InventoryReservationService::confirmForPaidOrder()`.
- **Deadlock resilience:** Variant rows are always locked in strict ascending ID order, and transient MySQL deadlocks (`1213`) / lock timeouts (`1205`) are retried up to 3 times with jittered backoff.
- **Browser callback is never trusted alone:** Server verifies HMAC signature **and** fetches authoritative payment details from Razorpay.

### D. Reservation Expiry & Late-Payment Flow
- Scheduled CLI command `php scripts/expire_reservations.php` (HTTP returns `403`):
  1. Queries due `active` reservations (`expires_at <= NOW()`).
  2. Processes each order in its own transaction using `SELECT ... FOR UPDATE SKIP LOCKED` so concurrent workers never double-release.
  3. Skips orders that already have a verified `captured`/`authorized` payment or confirmed reservation.
  4. Decrements `reserved_quantity`, sets `stock_reservations.status = 'expired'` (`released_at = NOW()`), sets `orders.order_status = 'cancelled'`, and logs sanitized summary metrics to `storage/logs/app.log`.
- **Late payment arriving after expiry:**
  - Locks order, reservations, and variants (ascending ID order).
  - If sufficient unreserved stock exists for every item → safely deducts `stock_quantity`, marks reservations `confirmed`, confirms order.
  - Otherwise → **never** decrements below zero; records `payments.status = 'captured'`, `orders.payment_status = 'paid'`, and flags `orders.order_status = 'manual_resolution'`.

### E. Admin Management Flow
- Every `/admin*` route executes `[AuthMiddleware, AdminMiddleware]` (plus `CsrfMiddleware` on `POST`).
- `AdminController` computes all dashboard metrics in **3 aggregate SQL queries**.
- `AdminOrderService` enforces an explicit transition allowlist (`pending → cancelled`, `confirmed → processing | cancelled`, `processing → shipped | cancelled`, `shipped → delivered`, `manual_resolution → cancelled`), writes immutable audit rows to `order_status_history`, and **never** lets admins modify `payment_status`, `order_items` snapshots, or signature state.
- `AdminInventoryService` updates physical `stock_quantity` transactionally under `FOR UPDATE`, rejects any value `< reserved_quantity`, never accepts `reserved_quantity` from forms, and logs every change in `inventory_adjustments`.
- Reservations, payments, and webhooks are strictly read-only monitoring views.

---

## 4. Database Interaction, SEO & Analytics
- **PDO (`app/Core/Database.php`):** Singleton connection with `ERRMODE_EXCEPTION`, `EMULATE_PREPARES => false`, `DEFAULT_FETCH_MODE => FETCH_ASSOC`, and `utf8mb4_unicode_ci`.
- **Analytics (`AnalyticsService.php`, `analytics.js`):** Optional GA4; disabled cleanly when `GA4_MEASUREMENT_ID` is absent. `purchase` uses an atomic `UPDATE orders SET ga4_purchase_sent_at = NOW() WHERE id = ? AND user_id = ? AND payment_status = 'paid' AND ga4_purchase_sent_at IS NULL LIMIT 1` claim so refreshes and concurrent requests emit at most one event (and only when GA4 is enabled and the owner views the order).
- **SEO (`SeoService.php`, `SeoController.php`, `MediaService.php`):** Dynamic meta tags, canonical URLs, Schema.org `Product`/`Offer` JSON-LD (zero invented brands/ratings), active-only `GET /sitemap.xml`, `public/robots.txt`, and progressive `<picture>` WebP fallback lookup.
