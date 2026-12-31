<div align="center">

  <img src="public/assets/images/trailcart-logo.png" alt="TrailCart Logo" width="220" />

  <h1>TrailCart</h1>

  <p><strong>Gear up. Get out. Go further.</strong></p>

  <p>
    A mobile-first travel and outdoor gear e-commerce web application built from scratch with
    <strong>PHP 8.2+</strong>, <strong>MySQL / MariaDB</strong>, and a custom MVC architecture —
    focused on real-world backend reliability, transaction-safe inventory, and secure payment verification workflows.
  </p>

  <p>
    <a href="https://trailcart.free.nf"><strong>Live Demo</strong></a> ·
    <a href="https://github.com/gahanad/TrailCart"><strong>GitHub Repository</strong></a> ·
    <a href="#backend-engineering--the-interesting-part"><strong>Backend Engineering</strong></a> ·
    <a href="#local-setup"><strong>Local Setup</strong></a> ·
    <a href="docs/ARCHITECTURE.md"><strong>Architecture Docs</strong></a>
  </p>

  <p>
    <a href="https://github.com/gahanad/TrailCart/actions/workflows/ci.yml">
      <img src="https://github.com/gahanad/TrailCart/actions/workflows/ci.yml/badge.svg" alt="TrailCart CI" />
    </a>
  </p>

</div>

---

## The Idea

Imagine someone planning a weekend trek. They need a durable backpack, an insulated bottle, and reliable camp lighting — each with different sizes, colors, prices, and stock counts.

**TrailCart** lets travelers browse outdoor gear, pick the exact variant they need, manage a persistent cart across guest and signed-in sessions, and check out through a structured order and reservation flow.

**The problem it solves:** Many portfolio e-commerce projects rely on frameworks that hide critical backend logic — or skip pricing integrity, stock locking, and payment verification altogether. TrailCart keeps those mechanics visible, deliberate, and testable without Laravel or heavy frontend frameworks.

**Built for:**
- **Outdoor travelers & campers** looking for a clean, responsive storefront to pick gear variants and track their orders.
- **Store administrators** who need safe product, order, inventory, reservation, payment, and webhook monitoring.
- **Developers & reviewers** evaluating how authentication, concurrency control, and payment reliability work under the hood.

---

## Feature Highlights

### Customer Experience
- **Responsive storefront** with featured gear (`GET /`) and paginated product catalogue (`GET /products`)
- **Product detail pages** (`GET /products/{slug}`) with dynamic ES6+ variant selection (price, SKU, specs, and live stock availability)
- **Persistent shopping cart** (`GET /cart` + `/api/cart*` JSON API) backed by PHP sessions for guests and MySQL/MariaDB for signed-in users
- **Automatic guest-to-user cart merging** on login, capped at available stock and active status
- **Account registration & authentication** with generic error feedback and rate-limited login attempts
- **Checkout & order summary** (`GET /checkout`) with server-side delivery validation, 15-minute stock holds, and immutable item/address snapshots
- **Order confirmation & status page** (`GET /orders/{orderNumber}`) restricted to the order owner or an admin
- **SEO & optional analytics** including dynamic metadata, canonical URLs, `GET /sitemap.xml`, `robots.txt`, Schema.org `Product` / `Offer` JSON-LD, and optional GA4 e-commerce events (`view_item`, `add_to_cart`, `begin_checkout`, and idempotent `purchase`)

### Admin Experience
Protected behind both `AuthMiddleware` and `AdminMiddleware` (`403` for non-admin users):
- **Operational dashboard** (`GET /admin`) powered by aggregated SQL queries (no N+1 queries)
- **Product management** (`GET /admin/products`) — create, edit, and deactivate products without breaking historical orders
- **Order management** (`GET /admin/orders`) — paginated filters, immutable order snapshots, and allowlisted status transitions with audit history
- **Inventory management** (`GET /admin/inventory`) — monitor physical, reserved, and available stock per SKU, with audited physical stock adjustments
- **Monitoring views** (read-only) for active/expired **reservations** (`/admin/reservations`), **payments** (`/admin/payments`), and **webhook events** (`/admin/webhooks`)

### Backend Engineering
- **Custom MVC architecture** with OOP, strict types, namespaces, and PSR-4 autoloading via Composer
- **RESTful JSON APIs** for cart operations, checkout orders, Razorpay payment verification, and webhooks
- **Database transactions & row-level locking** (`SELECT ... FOR UPDATE`) to prevent overselling under concurrent checkouts
- **Temporary inventory reservations** with `FOR UPDATE SKIP LOCKED` CLI expiry and late-payment handling
- **Idempotent webhook processing** backed by raw-body HMAC-SHA256 verification and `UNIQUE(gateway, event_id)`
- **Defense-in-depth security** — `password_hash()`, prepared PDO statements, CSRF tokens, strict sessions, RBAC, tightened CSP, and secret-redacting error handling

---

## Tech Stack

| Technology | Responsibility |
| --- | --- |
| **PHP 8.2+** *(audited for 8.4)* | Core backend runtime, OOP MVC architecture, strict types, PSR-4 autoloading, and CLI scripts |
| **MySQL 8.0+ / MariaDB 11.8+** | Relational storage (InnoDB, `utf8mb4`), `DECIMAL(10,2)` pricing, `CHECK` constraints, transactions, and row locking |
| **PDO** | Parameterized SQL queries (`ATTR_EMULATE_PREPARES => false`), exception error mode, and transaction control |
| **Composer** | PSR-4 autoloading (`TrailCart\` → `app/`), helper loading, and `vlucas/phpdotenv` dependency management |
| **JavaScript (ES6+)** | Variant selection, Fetch API cart/checkout interactions, password toggles, and optional GA4 event hooks |
| **Tailwind CSS v3.4.17** | Mobile-first responsive styling compiled locally to minified `public/assets/css/app.css` (zero CDN dependency) |
| **HTML5** | Semantic, accessible server-rendered templates with escaped dynamic output |
| **Razorpay REST API v1** *(abstracted)* | TEST-mode payment order creation, signature verification, and webhook handling via `PaymentGatewayInterface` |
| **GitHub Actions** | Automated CI pipeline running Composer validation, PHP/JS syntax checks, and isolated MySQL 8.0 integration suites |

---

## How It Works

Every customer purchase moves through a server-validated sequence where the browser never dictates prices, totals, or payment status:

```mermaid
flowchart TD
    A["Browse Products (/products)"] --> B["Select Variant & Add to Cart"]
    B --> C{"Signed In?"}
    C -- No --> D["Save in Session Guest Cart"]
    C -- Yes --> E["Save in Database Cart"]
    D --> F["Login / Register (Auto-Merge Cart)"]
    F --> G["Proceed to Checkout (/checkout)"]
    E --> G
    G --> H["Submit Shipping Details"]
    H --> I["Validate Stock & Create Pending Order (Transaction)"]
    I --> J["Reserve Inventory (15-min TTL)"]
    J --> K["Initialize Payment (Razorpay Order)"]
    K --> L["Verify Signature & Confirm Order"]
```

---

## Backend Engineering — The Interesting Part

This is where TrailCart focuses most of its effort — solving the subtle problems that break simple e-commerce apps in production.

### A. Custom MVC Architecture
Instead of leaning on a full-stack framework, every request passes through a small, explicit pipeline:
- **Front Controller (`public/index.php`)** loads environment config, registers the global `ErrorHandler`, applies security headers/CSP, starts the session, and dispatches routes.
- **Router (`app/Core/Router.php`)** matches `GET`, `POST`, `PATCH`, and `DELETE` paths with route parameters and runs attached middleware (`AuthMiddleware`, `AdminMiddleware`, `CsrfMiddleware`).
- **Controllers** keep HTTP handling thin — reading input, calling services, and returning escaped PHP views or JSON responses.
- **Services & Repositories** separate business rules (pricing, cart merging, checkout, reservations, payments) from raw PDO SQL queries.
- **Models** represent domain data (`User`, `Product`, `ProductVariant`, `Cart`, `CartItem`, `StockReservation`) and expose safe helpers.

### B. Persistent Shopping Cart
- **Guests** can add items right away; only `{ variant_id => quantity }` is stored in the session — never product prices.
- **Signed-in users** persist cart items in `carts` and `cart_items` (one cart per user, unique per variant).
- **On login (`CartService::mergeGuestCartIntoUser`)**, guest cart quantities are merged with the user's existing DB cart, skipping inactive items and capping quantities at current available stock and the per-item limit (`99`), then clearing the guest cart.
- **Authoritative math:** Every cart response recalculates unit prices and subtotals from MySQL/MariaDB using exact integer-paise arithmetic.

### C. Transaction-Safe Checkout
When two customers click "Place Order" for the last trekking backpack at the same instant, a naive `SELECT` followed by `UPDATE` lets both succeed and oversells the item.

TrailCart prevents this inside a single InnoDB transaction (`OrderService` + `InventoryReservationService`):
1. Sort target variant IDs in **ascending numeric order** (`ksort`) to avoid deadlocks when two carts share multiple items.
2. Lock those rows with **`SELECT ... FOR UPDATE`**.
3. Re-validate active status and `available = stock_quantity - reserved_quantity` against the locked rows.
4. Insert the pending order, immutable `order_items` snapshots, delivery address snapshot, and `stock_reservations` records.
5. Increment `reserved_quantity` and commit. If anything fails, the entire transaction rolls back — and database `CHECK (reserved_quantity <= stock_quantity)` acts as a final safety net.

### D. Inventory Reservation
Rather than subtracting physical stock before a customer pays, TrailCart separates inventory into three concepts:
- **Physical stock** (`stock_quantity`) — units actually on hand.
- **Reserved stock** (`reserved_quantity`) — units temporarily held by pending checkouts (15-minute TTL).
- **Available stock** (`stock_quantity - reserved_quantity`) — units still open for new buyers.

When payment succeeds before expiry, both `stock_quantity` and `reserved_quantity` decrease by the order quantity and the reservation becomes `confirmed`. When an unpaid reservation expires, the CLI job (`scripts/expire_reservations.php`) locks expired rows with `FOR UPDATE SKIP LOCKED`, releases `reserved_quantity`, marks the reservation `expired`, and cancels the unpaid order.

If a **late payment** arrives after expiry:
- **Stock still available?** TrailCart reacquires and deducts stock safely, confirming the order.
- **Stock gone?** TrailCart never oversells — it preserves the verified payment and flags the order as `manual_resolution` for admin review.

### E. Payment Reliability
`PaymentService` talks to payments through `PaymentGatewayInterface`, with `RazorpayGateway` implementing the official REST API v1 over PHP `curl` (no bulky SDK archive; `rzp_live_` keys are blocked so only TEST mode is permitted).

Key reliability safeguards:
- **Order reuse:** Pending Razorpay order IDs are safely reused on retry instead of creating orphaned gateway orders.
- **HMAC-SHA256 verification:** Both checkout callbacks and raw-body webhooks are verified server-side with `hash_equals()`.
- **Shared confirmation path:** Callback verification and webhooks call the same transactional `InventoryReservationService::confirmForPaidOrder()` method.

> **Example: What happens if Razorpay sends the same webhook twice?**
>
> 1. **Delivery #1** (`event_id: evt_123`): Signature passes. `PaymentRepository::recordWebhookEvent()` inserts `('razorpay', 'evt_123', ...)` into `webhook_events`. Processing runs inside a DB transaction, confirms the order/reservation, and marks the event `processed`.
> 2. **Delivery #2** (`event_id: evt_123`): Signature passes. Inserting the same `(gateway, event_id)` hits MySQL/MariaDB's `UNIQUE KEY uq_webhook_events_gateway_event` (error `1062`). TrailCart catches it cleanly, skips re-processing, and returns HTTP `200` (`"Webhook event already received."`) so the gateway stops retrying.

If the provider omits an event ID header, TrailCart falls back to a deterministic SHA-256 hash of the raw request body (`sha256_<hash>`).

### F. Security
- **Password hashing:** `password_hash()` with `PASSWORD_DEFAULT` and `password_verify()`, plus dummy-hash timing mitigation during login.
- **Prepared SQL statements:** Every query uses PDO prepared statements with emulated prepares disabled.
- **CSRF protection:** `random_bytes(32)` tokens validated via `hash_equals()` on state-changing routes (HTTP `419` on failure). Webhooks bypass CSRF and authenticate via HMAC signature instead.
- **Session security:** `HttpOnly`, `SameSite=Lax`, `session.use_strict_mode=1`, 2-hour idle timeout, session ID regeneration on login, and proxy-aware `Secure` cookies only when `REMOTE_ADDR` matches configured `TRUSTED_PROXIES`.
- **Role-based access control:** `customer` vs `admin` enforced server-side (`AuthMiddleware` + `AdminMiddleware`). Admin accounts can only be created via CLI (`scripts/create_admin.php`), never through public registration.
- **Secrets & headers:** All credentials live in environment variables (`getenv()` / `.env`), never in frontend JS or Git. Production responses remove `X-Powered-By`, enforce a tightened CSP (no Tailwind CDN, no `'unsafe-inline'` in `script-src`), set conditional HSTS over confirmed HTTPS, and redact secrets in private error logs via `ErrorHandler`.

---

## System Architecture

```mermaid
flowchart LR
    Browser["Browser (HTML5, Tailwind CSS, ES6+ JS)"] -->|HTTP / Fetch API| Front["public/index.php (Front Controller)"]

    subgraph App["TrailCart Custom PHP MVC"]
        Front --> Env["Env, ErrorHandler, Headers & Session"]
        Env --> Router["Router & Middleware (Auth / Admin / CSRF)"]
        Router --> Controllers["Controllers (Web & JSON API)"]
        Controllers --> Services["Services (Auth, Cart, Order, Payment, Inventory, Admin, SEO, Analytics)"]
        Services --> Repos["Repositories (PDO Queries)"]
        Repos --> Models["Models & Domain Objects"]
    end

    Repos -->|Prepared Statements & Transactions| DB[("MySQL 8.0 / MariaDB 11.8 (InnoDB)")]
    Services <-->|REST API v1 & HMAC Webhooks| Razorpay["Razorpay Gateway (TEST Mode Abstraction)"]
```

For full request lifecycle sequence diagrams, see [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

---

## Database Design

TrailCart uses **13 application tables** plus **`schema_migrations`**, all on InnoDB with `utf8mb4_unicode_ci` and `DECIMAL(10,2)` for money (never `FLOAT`/`DOUBLE`). Migrations contain no hardcoded database names, so they run cleanly on local or managed hosts.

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

| Group | Tables | Purpose |
| --- | --- | --- |
| **Accounts & Security** | `users`, `login_attempts` | Customer/admin accounts (`UNIQUE email`) and login rate limiting (`5` failures / `15 min`) |
| **Catalogue & Inventory** | `products`, `product_variants`, `stock_reservations`, `inventory_adjustments` | Active gear, sellable SKUs with `CHECK` constraints, 15-min checkout holds, and admin stock adjustment logs |
| **Cart & Orders** | `carts`, `cart_items`, `orders`, `order_items`, `order_status_history` | Authenticated carts, historical orders (decoupled `payment_status` & `order_status`, shipping snapshot, GA4 flag), item snapshots, and status audit trail |
| **Payments & Webhooks** | `payments`, `webhook_events` | Razorpay order/payment attempts (nullable `gateway_payment_id`) and idempotent webhook event log (`UNIQUE(gateway, event_id)`) |
| **Migrations** | `schema_migrations` | Tracks applied SQL files and execution timestamps |

Full column-level documentation, constraints, and indexes are in [docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md).

---

## Project Structure

```text
trailcart/
├── .github/workflows/
│   └── ci.yml                  # GitHub Actions CI workflow
├── app/
│   ├── Controllers/            # 12 HTTP & API controllers (storefront, auth, cart, checkout, payment, admin, SEO)
│   ├── Core/                   # Router, Controller, Database, Session, Csrf, Env, ErrorHandler, MigrationRunner
│   ├── Helpers/auth.php        # Escaping, auth, CSRF, and cart badge helpers
│   ├── Middleware/             # AuthMiddleware, AdminMiddleware, CsrfMiddleware
│   ├── Models/                 # User, Product, ProductVariant, Cart, CartItem, StockReservation
│   ├── Repositories/           # PDO data-access layer (no SQL inside controllers)
│   └── Services/               # Business logic, RazorpayGateway abstraction, reservations, SEO & GA4
├── config/                     # Environment-driven app, database, razorpay & analytics configs
├── database/
│   ├── migrations/             # Portable SQL migrations (001–006)
│   └── seeds/                  # Idempotent starter catalogue seed (3 products, 6 variants)
├── docs/                       # Architecture, DB design, migrations, payment guide & audit reports
├── public/                     # Sole web document root
│   ├── .htaccess               # Apache routing & file protection
│   ├── index.php               # Front controller, CSP & security headers
│   ├── robots.txt              # Search engine crawl rules
│   ├── assets/                 # Compiled Tailwind CSS, JS modules, product SVGs & TrailCart logo
│   └── views/                  # Server-rendered PHP templates
├── resources/css/app.css       # Tailwind CSS source entrypoint
├── routes/web.php              # Central route registry
├── scripts/                    # CLI-only tools: migrate.php, create_admin.php, expire_reservations.php
├── storage/                    # Writable logs/ and cache/ directories
├── tests/                      # Step 1–9 validation reports & integration suites (Steps 2–8)
├── .env.example                # Safe environment variable template
├── composer.json               # PHP dependencies & PSR-4 autoload config
├── package.json                # Local Tailwind CSS build scripts
└── tailwind.config.js          # Tailwind source paths & theme config
```

---

## Local Setup

### Prerequisites
- **PHP 8.2+** with `pdo`, `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`, `bcmath`, `ctype`, `xml`, `dom`, `simplexml`
- **MySQL 8.0.1+** or **MariaDB 10.6+** (required for `CHECK` constraints and `FOR UPDATE SKIP LOCKED`)
- **Composer v2**
- **Node.js `>= 18.0.0`** & npm *(only required if rebuilding Tailwind CSS; `public/assets/css/app.css` is precompiled)*

### Setup Steps

1. **Clone the repository**
   ```bash
   git clone https://github.com/gahanad/TrailCart.git
   cd TrailCart
   ```

2. **Install Composer dependencies**
   ```bash
   composer install
   ```
   *(If you plan to edit CSS or templates, also run `npm install`.)*

3. **Configure environment variables**
   ```bash
   cp .env.example .env
   ```
   *(On Windows PowerShell: `Copy-Item .env.example .env`.)*

   Update your local database settings in `.env`:
   - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - Keep `APP_ENV=local`, `APP_DEBUG=true`, and `FORCE_HTTPS=false` for local HTTP development.
   - Leave `RAZORPAY_*` and `GA4_MEASUREMENT_ID` empty unless testing those integrations. Never commit `.env`.

4. **Create an empty database**
   ```sql
   CREATE DATABASE trailcart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

5. **Run migrations & seed starter gear**
   ```bash
   php scripts/migrate.php status
   php scripts/migrate.php up
   mysql -u root -p trailcart < database/seeds/001_seed_initial_data.sql
   ```
   This seeds 3 starter products (`Trekking Backpack`, `Portable Camping Lantern`, `Insulated Travel Bottle`) and 6 variants with INR pricing. No admin password is hardcoded.

6. **Rebuild Tailwind CSS (optional)**
   ```bash
   npm run build:css    # minified production build
   npm run dev:css      # watch mode during development
   ```

7. **Start the local server**
   ```bash
   php -S localhost:8000 -t public public/index.php
   ```
   Visit `http://localhost:8000`.

8. **Create an administrator account (CLI only)**
   ```bash
   php scripts/create_admin.php
   ```
   Sign in at `/login` and open `/admin`.

*(On Windows with XAMPP, replace `php` with `C:\xampp\php\php.exe` if PHP is not on your `PATH`.)*

---

## Testing and CI

TrailCart includes a hosting-independent GitHub Actions workflow ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) that runs on pushes to all branches and pull requests targeting `main`. It validates `composer.json`, builds an optimized autoloader, lints all non-vendor PHP files, checks JS syntax with `node --check`, spins up an isolated `mysql:8.0` service (`trailcart_test`), runs migrations `001`–`006` + seed, and executes the Step 2–8 integration suites.

### Running Tests Locally
Always point tests at a **disposable database** (`trailcart_test`):

```bash
composer validate --strict
composer dump-autoload --optimize
node --check public/assets/js/analytics.js
node --check public/assets/js/auth.js
node --check public/assets/js/cart.js
node --check public/assets/js/checkout.js
node --check public/assets/js/products.js

DB_DATABASE=trailcart_test php tests/integration/setup_test_db.php
DB_DATABASE=trailcart_test php tests/integration/test_step2.php
DB_DATABASE=trailcart_test php tests/integration/test_step3.php
DB_DATABASE=trailcart_test php tests/integration/test_step4.php
DB_DATABASE=trailcart_test php tests/integration/test_step5.php
DB_DATABASE=trailcart_test php tests/integration/test_step6.php
DB_DATABASE=trailcart_test php tests/integration/test_step7.php
DB_DATABASE=trailcart_test php tests/integration/test_step8.php
```

### Recorded Validation Results
Results recorded from isolated local runs against MySQL 8.0.35 (`trailcart_test`) and PHP 8.2.12:

| Check / Suite | Recorded Result | Report |
| --- | --- | --- |
| Integration suites (`test_step2`–`test_step8`) | **271 passed, 0 failed** | [tests/STEP9_CI_VALIDATION.md](tests/STEP9_CI_VALIDATION.md) |
| Production hardening checks (Step 9B) | **32 passed, 0 failed** | [docs/PRODUCTION_HARDENING_VALIDATION.md](docs/PRODUCTION_HARDENING_VALIDATION.md) |
| Migration portability checks (Step 9C) | **15 passed, 0 failed** | [docs/DATABASE_MIGRATIONS.md](docs/DATABASE_MIGRATIONS.md) |
| Local Tailwind CSS & CSP checks (Step 9D) | **19 passed, 0 failed** | [docs/FRONTEND_BUILD.md](docs/FRONTEND_BUILD.md) |
| Responsive browser QA (`375px`–`1366px`, post `BUG-01` fix) | **28/28 passed**, 0 console/CSP errors | [docs/FINAL_BROWSER_VERIFICATION.md](docs/FINAL_BROWSER_VERIFICATION.md) |

> **Transparency note:** Payment tests use mocked gateway responses (`MockRazorpayGateway`). The GitHub Actions workflow has been validated locally mirroring CI steps; check the Actions tab on GitHub for the latest remote runner status.

---

## Live Deployment

- **Live URL:** [https://trailcart.free.nf](https://trailcart.free.nf)
- **Hosting:** InfinityFree (free tier) with hosted **MariaDB 11.8.10**
- **Deployment setup:** Pre-built `vendor/` and minified `public/assets/css/app.css`, protected root `.htaccess`, environment variables stored privately outside Git, and database schema imported via phpMyAdmin.

### Current Deployment Limitations
Because TrailCart is currently hosted on a free tier without SSH, cron jobs, or live merchant credentials:
- **Real Razorpay payment processing has not been verified** — payment code is implemented for TEST mode and exercised only with mocked gateway responses (`rzp_live_` is intentionally blocked).
- **External Razorpay webhook delivery has not been verified** — InfinityFree's anti-bot protection blocks automated external HTTP callbacks.
- **Automatic reservation expiry is not scheduled** — `scripts/expire_reservations.php` requires CLI cron/Task Scheduler support, which is unavailable on InfinityFree.
- **MariaDB 11.8.10 compatibility** was verified via static SQL audit ([docs/MARIADB_COMPATIBILITY_AUDIT.md](docs/MARIADB_COMPATIBILITY_AUDIT.md)); local automated tests ran on MySQL 8.0.35.

Full production hosting requirements are listed in [docs/PRODUCTION_READINESS_AUDIT.md](docs/PRODUCTION_READINESS_AUDIT.md).

---

## What I Learned

- **Backend architecture:** Structuring a maintainable MVC app with clear Controller → Service → Repository boundaries without relying on framework conventions.
- **Database transactions:** Designing atomic checkout flows with consistent `DECIMAL(10,2)` pricing, `CHECK` constraints, and immutable order/address snapshots.
- **Concurrency & race conditions:** Using deterministic ascending lock ordering, `SELECT ... FOR UPDATE`, and `SKIP LOCKED` to prevent overselling and deadlocks.
- **Payment reliability:** Keeping `order_status` separate from `payment_status`, verifying HMAC signatures server-side, handling duplicate webhooks idempotently, and planning for late payments after expiry.
- **Secure application development:** Combining CSRF tokens, strict sessions, rate limiting, secret-redacting error handlers, RBAC, and a tightened Content Security Policy.
- **Deployment & environment portability:** Making migrations database-name agnostic, removing CDN dependencies in favor of compiled CSS, and adapting cleanly to real hosting constraints.

---

## Future Improvements

These items are **planned** and not yet implemented:
- [ ] End-to-end verification against live Razorpay TEST mode APIs and external webhooks on a VPS or cloud host
- [ ] Scheduled execution of `scripts/expire_reservations.php` via cron on a hosting platform that supports CLI jobs
- [ ] Automated CI/CD deployment pipeline (currently CI only)
- [ ] Expanded integration and multi-process concurrency testing on MariaDB 11.8+
- [ ] Product search, category filtering, customer order history list, and admin variant management UI
- [ ] Database/Redis session storage for multi-instance deployments, email notifications, and refund workflows

---

## Additional Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — MVC layers, request lifecycle, and flow diagrams
- [docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md) — Full schema, constraints, indexes, and lifecycles
- [docs/DATABASE_MIGRATIONS.md](docs/DATABASE_MIGRATIONS.md) — Portable CLI migration runner guide
- [docs/PAYMENT_TESTING_GUIDE.md](docs/PAYMENT_TESTING_GUIDE.md) — Mocked vs live Razorpay TEST verification
- [docs/FRONTEND_BUILD.md](docs/FRONTEND_BUILD.md) — Tailwind CSS v3 build pipeline & CSP notes
- [docs/PRODUCTION_READINESS_AUDIT.md](docs/PRODUCTION_READINESS_AUDIT.md) — Readiness audit & hosting requirements
- [docs/FINAL_BROWSER_VERIFICATION.md](docs/FINAL_BROWSER_VERIFICATION.md) — Responsive browser QA & `BUG-01` fix
- [docs/MARIADB_COMPATIBILITY_AUDIT.md](docs/MARIADB_COMPATIBILITY_AUDIT.md) — MariaDB 11.8.10 static audit

---

<div align="center">

  <p><em>Pack light, engineer carefully, and leave every trail better than you found it.</em></p>

  <p>
    <a href="https://trailcart.free.nf">Live Demo</a> ·
    <a href="https://github.com/gahanad/TrailCart">GitHub Repository</a>
  </p>

</div>
