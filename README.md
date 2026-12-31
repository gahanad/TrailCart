# TrailCart

![TrailCart CI](https://github.com/OWNER/REPO/actions/workflows/ci.yml/badge.svg)

A production-oriented, responsive travel gear e-commerce **web application** built from scratch with **PHP 8.2+**, **MySQL 8.0+ (InnoDB)**, **PDO**, **Composer**, **Tailwind CSS v3**, and a lightweight **custom MVC** architecture — without Laravel or heavy frontend frameworks.

> **Project Status:** Core application, security hardening, portable CLI migration runner, local Tailwind CSS build, strict CSP, responsive browser verification (`28/28` across `375px`–`1366px`), and isolated automated test suite (**318+ assertions passing**, see [Test Results](#automated-testing)) are complete. Real Razorpay TEST/live gateway transactions, remote GitHub Actions execution, and live hosting deployment remain pending (see [Current Limitations](#current-limitations)).

---

## Problem Statement & Objectives

Most student and portfolio e-commerce demos rely on frameworks that hide critical backend mechanics — or cut corners on pricing integrity, payment verification, and concurrent inventory safety.

**TrailCart** was engineered to solve real-world e-commerce backend problems explicitly:
- **Zero client trust:** Authoritative prices, subtotals, totals, and stock availability are always computed server-side from MySQL using integer-paise arithmetic.
- **Race-condition-safe inventory:** Transactional `SELECT ... FOR UPDATE` row locking in deterministic ascending ID order prevents overselling the last unit under concurrent checkouts.
- **Decoupled, verifiable payments:** Order status and payment status are tracked separately; payments require server-side HMAC-SHA256 verification and idempotent webhook processing.
- **Clean custom MVC:** Demonstrates OOP, PSR-4 autoloading, middleware pipelines, Service/Repository separation, secure sessions, CSRF protection, and portable SQL migrations without framework magic.

---

## Main Features

### Customer Storefront
- Responsive hero homepage with curated featured gear (`GET /`)
- Paginated product catalogue (`GET /products`) and product detail pages (`GET /products/{slug}`)
- Dynamic ES6+ variant selector (updates price, SKU, attributes, and real-time available stock)
- Persistent shopping cart (`GET /cart` + JSON Fetch API `/api/cart*`) supporting guest session carts, authenticated DB carts, and automatic cart merge on login
- Authenticated checkout (`GET /checkout`) with server-side validation, 15-minute inventory reservation, and immutable order/address/item snapshots
- Order confirmation & status tracking (`GET /orders/{orderNumber}`) restricted to order owner or admin

### Payments & Reservations
- Razorpay REST API v1 integration (`TEST MODE` only; `rzp_live_` keys strictly blocked)
- Reusable pending Razorpay order attempts to avoid duplicate gateway orders
- Server-side HMAC-SHA256 verification for both checkout callbacks and raw-body webhooks (`POST /api/webhooks/razorpay`)
- Idempotent `webhook_events` tracking (`UNIQUE(gateway, event_id)`)
- Transactional inventory reservations with CLI auto-expiry (`scripts/expire_reservations.php`) using `FOR UPDATE SKIP LOCKED`
- Explicit late-payment policy (safe stock reacquisition or `manual_resolution` review — never silent oversell or discarded payment)

### Admin Operations (`AuthMiddleware` + `AdminMiddleware`)
- Operational dashboard (`GET /admin`) using 3 aggregated SQL queries (zero N+1)
- Product management (`GET /admin/products`, create/edit/deactivate — preserves historical orders)
- Order management (`GET /admin/orders`, paginated filters, detail view with immutable snapshots, audited status transitions)
- Inventory monitoring & audited physical stock adjustments (`GET /admin/inventory`, never allows editing `reserved_quantity` directly)
- Read-only monitoring for reservations (`/admin/reservations`), payments (`/admin/payments`), and webhooks (`/admin/webhooks`)

### SEO, Analytics & Hardening
- Optional GA4 integration (`GA4_MEASUREMENT_ID`) with `view_item`, `add_to_cart`, `begin_checkout`, and **server-side idempotent** `purchase` tracking (`orders.ga4_purchase_sent_at`)
- Dynamic `<title>`, `<meta name="description">`, canonical URLs, fail-safe `noindex, nofollow` defaults, dynamic `GET /sitemap.xml`, and `public/robots.txt`
- Schema.org `Product` / `Offer` JSON-LD on product detail pages (strictly from real DB rows; zero invented ratings or brands)
- Locally compiled minified Tailwind CSS v3 (`public/assets/css/app.css`) with zero CDN dependency
- Tightened CSP (`script-src` without CDN or `'unsafe-inline'`), trusted reverse-proxy HTTPS detection, opt-in `FORCE_HTTPS` redirect, conditional HSTS, and global secret-redacting `ErrorHandler`

---

## Technology Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.2+ (OOP, strict types, namespaces, PSR-12, PSR-4) |
| Architecture | Custom lightweight MVC + Middleware + Service + Repository |
| Database | MySQL 8.0+ (InnoDB, `utf8mb4_unicode_ci`, `DECIMAL(10,2)`, PDO) |
| Dependencies | Composer (`vlucas/phpdotenv`), native PHP `curl` (no Razorpay SDK archive dependency) |
| Frontend | Semantic HTML5, locally built Tailwind CSS v3.4.17, ES6+ JavaScript, Fetch API |
| Web Server | Apache (`public/.htaccess` with `mod_rewrite`) or PHP built-in server for local dev |
| Testing & CI | Custom PHP integration suites (Steps 2–8, 9B, 9C, 9D) + GitHub Actions workflow (`.github/workflows/ci.yml`) |

---

## Architecture Overview

TrailCart separates HTTP routing, authorization, business logic, and SQL persistence across clean layers:

```text
HTTP Request → public/index.php → Env / ErrorHandler / Security Headers / Session
             → Router → Middleware (Auth / Admin / CSRF)
             → Controller → Service Layer → Repository Layer → MySQL 8 (PDO)
             → Escaped PHP View / JSON Response
```

For full request lifecycle diagrams, sequence flows, and design decisions, see **[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)**.

---

## Project Directory Structure

```text
trailcart/
├── .github/workflows/
│   └── ci.yml                       # Hosting-independent GitHub Actions CI
├── app/
│   ├── Controllers/                 # 12 HTTP & API controllers (Home, Product, Cart, Checkout, Payment, Auth, Seo, Admin*)
│   ├── Core/                        # Router, Controller, Database, Session, Csrf, Env, ErrorHandler, MigrationRunner
│   ├── Helpers/auth.php             # e(), auth_*(), is_admin(), csrf_*(), cart_badge_count()
│   ├── Middleware/                  # AuthMiddleware, AdminMiddleware, CsrfMiddleware
│   ├── Models/                      # User, Product, ProductVariant, Cart, CartItem, StockReservation
│   ├── Repositories/                # Product, Cart, Order, Payment, StockReservation, AdminMonitoring
│   └── Services/                    # Auth, Product, Cart, Order, Payment, RazorpayGateway, InventoryReservation,
│                                    # AdminOrder, AdminInventory, Analytics, Seo, Media
├── config/
│   ├── app.php                      # APP_ENV, APP_DEBUG, APP_URL, FORCE_HTTPS, TRUSTED_PROXIES, timezone, currency
│   ├── database.php                 # DB_* PDO connection settings (utf8mb4, emulate prepares disabled)
│   ├── razorpay.php                 # RAZORPAY_* TEST-mode settings & API timeouts
│   └── analytics.php                # Optional GA4_MEASUREMENT_ID validation
├── database/
│   ├── migrations/                  # Portable sequential SQL migrations (001–006; no hardcoded DB name)
│   └── seeds/001_seed_initial_data.sql
├── docs/                            # Architecture, DB design, migration, payment, frontend, audit & verification docs
├── public/                          # Sole web document root
│   ├── .htaccess                    # Apache rewrite, dotfile/view protection, disables directory listing
│   ├── index.php                    # Front controller & security headers/CSP
│   ├── robots.txt                   # Search engine crawl directives
│   ├── assets/
│   │   ├── css/app.css              # Locally compiled minified Tailwind CSS v3 (~24.8 KB)
│   │   ├── images/                  # SVG illustrations (+ product-placeholder.svg)
│   │   └── js/                      # analytics.js, auth.js, cart.js, checkout.js, products.js
│   └── views/                       # Escaped PHP templates (layouts, auth, products, cart, checkout, orders, admin, errors/500)
├── resources/css/app.css            # Tailwind source entrypoint
├── routes/web.php                   # Central GET/POST/PATCH/DELETE route registry
├── scripts/
│   ├── migrate.php                  # CLI-only migration runner (up | status)
│   ├── create_admin.php             # CLI-only interactive admin creator
│   └── expire_reservations.php      # CLI-only scheduled reservation expiry job
├── storage/                         # Writable logs/ and cache/ (ignored by Git except .gitkeep)
├── tests/
│   ├── integration/                 # Portable Step 2–8 suites, setup_test_db.php, ci_router.php, concurrent workers
│   └── STEP1..STEP9_CI_VALIDATION.md
├── .env.example
├── composer.json
├── package.json
└── tailwind.config.js
```

---

## Database Design Overview

MySQL 8.0+ (InnoDB, `utf8mb4_unicode_ci`) with **13 application tables** plus **`schema_migrations`**:
- **Accounts & Security:** `users`, `login_attempts`
- **Catalogue & Inventory:** `products`, `product_variants` (`available = stock_quantity - reserved_quantity`), `stock_reservations`, `inventory_adjustments`
- **Shopping & Orders:** `carts`, `cart_items`, `orders`, `order_items`, `order_status_history`
- **Payments & Webhooks:** `payments`, `webhook_events`
- **Tracking:** `schema_migrations`

All monetary fields use `DECIMAL(10,2)`. Full ER diagram, foreign keys, unique constraints, CHECK constraints, and lifecycle rules are documented in **[docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md)**.

---

## Installation Prerequisites

- **PHP 8.2+** with extensions: `pdo`, `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`, `bcmath`, `ctype`, `xml`, `dom`, `simplexml`
- **MySQL 8.0.1+** (required for `CHECK` constraint enforcement and `FOR UPDATE SKIP LOCKED`)
- **Composer v2**
- **Node.js `>= 18.0.0`** & npm *(only needed to rebuild Tailwind CSS; `public/assets/css/app.css` is already compiled)*
- **Apache** with `mod_rewrite` enabled (for production/XAMPP) or PHP's built-in server (for local development)

---

## Local Setup (Windows / XAMPP)

1. **Clone the repository**
   ```powershell
   git clone <your-repo-url> trailcart
   cd trailcart
   ```

2. **Install Composer & npm dependencies**
   ```powershell
   C:\xampp\php\php.exe composer.phar install
   npm install
   ```
   *(If `composer` is on your `PATH`, simply run `composer install`.)*

3. **Create `.env` from `.env.example`**
   ```powershell
   Copy-Item .env.example .env
   ```
   Update `DB_USERNAME`, `DB_PASSWORD`, and `DB_DATABASE` in `.env`. Never commit `.env`.

4. **Create an empty MySQL database**
   ```sql
   CREATE DATABASE trailcart CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

5. **Run database migrations & seed starter catalog**
   ```powershell
   C:\xampp\php\php.exe scripts/migrate.php status
   C:\xampp\php\php.exe scripts/migrate.php up
   mysql -u root -p trailcart < database/seeds/001_seed_initial_data.sql
   ```
   *(For existing pre-Step-9C databases, follow the one-time `schema_migrations` backfill in [docs/DATABASE_MIGRATIONS.md](docs/DATABASE_MIGRATIONS.md#3-how-tracking-works-schema_migrations).)*

6. **Build CSS (optional unless editing styles/templates)**
   ```powershell
   npm run build:css     # production minified build
   npm run dev:css       # watch mode during development
   ```

7. **Start the application locally**
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
   ```
   Open `http://localhost:8000`.

8. **Create an administrator account (CLI only)**
   ```powershell
   C:\xampp\php\php.exe scripts/create_admin.php
   ```
   Sign in at `http://localhost:8000/login` and open `http://localhost:8000/admin`.

---

## Environment Variables

Defined in [.env.example](.env.example). Server/OS environment variables (`getenv()`) take precedence over `.env` values via `TrailCart\Core\Env`.

| Variable | Default | Purpose |
| --- | --- | --- |
| `APP_ENV` | `local` | Environment name (`local`, `staging`, `production`) |
| `APP_DEBUG` | `true` | Set `false` in production to suppress debug error output |
| `APP_URL` | `http://localhost` | Base URL for canonical links & `sitemap.xml` |
| `FORCE_HTTPS` | `false` | Enables `301`/`308` HTTP→HTTPS redirect (keep `false` locally) |
| `TRUSTED_PROXIES` | *(empty)* | Comma-separated proxy IPs/CIDRs trusted for `X-Forwarded-Proto` |
| `DB_HOST` | `127.0.0.1` | MySQL hostname |
| `DB_PORT` | `3306` | MySQL port |
| `DB_DATABASE` | `trailcart` | Target MySQL database name |
| `DB_USERNAME` | `root` | MySQL user |
| `DB_PASSWORD` | *(empty)* | MySQL password (keep secret) |
| `RAZORPAY_KEY_ID` | *(empty)* | Public TEST key (`rzp_test_...`; `rzp_live_` rejected) |
| `RAZORPAY_KEY_SECRET` | *(empty)* | Server-only API secret for HMAC verification & REST API |
| `RAZORPAY_WEBHOOK_SECRET` | *(empty)* | Server-only secret for raw-body webhook HMAC verification |
| `GA4_MEASUREMENT_ID` | *(empty)* | Optional GA4 ID (`G-...`); omitted safely when empty |

---

## Payment Testing

Razorpay is implemented against the official REST API v1 in **TEST mode only** and verified with mocked gateways in automated tests. Live credentials (`rzp_live_*`) are intentionally blocked in `RazorpayGateway`.

See **[docs/PAYMENT_TESTING_GUIDE.md](docs/PAYMENT_TESTING_GUIDE.md)** for:
- What is verified (mocked) vs not yet verified (real gateway)
- How to generate `rzp_test_` keys (no PAN/bank KYC required for TEST mode)
- Manual success, failure, retry, and webhook resend verification steps

---

## Automated Testing

Run all integration suites against a **disposable isolated database (`trailcart_test`)** so local data is never touched:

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

Validation checks:
```bash
composer validate --strict
composer dump-autoload --optimize
node --check public/assets/js/*.js
```

Latest verified totals (local isolated `trailcart_test` DB):
- **Steps 2–8 integration suites:** `271 passed, 0 failed` (`46 + 39 + 38 + 39 + 18 + 37 + 54`)
- **Step 9B production hardening suite:** `32 passed, 0 failed`
- **Step 9C migration portability suite:** `15 passed, 0 failed`
- **Step 9D CSS & CSP suite:** `19 passed, 0 failed`
- **PHP lint (`php -l`):** `93 passed, 0 failed` | **JS syntax (`node --check`):** `5/5 exit 0`
- **Responsive browser verification:** `28/28 passed` (`375×812`, `430×932`, `768×1024`, `1366×768`)

---

## Security Implementation

- **Authentication & RBAC:** `password_hash(PASSWORD_DEFAULT)` / `password_verify()`, dummy-hash timing mitigation, `login_attempts` rate limiting (`5` fails / `15 min`), CLI-only admin creation, `AuthMiddleware` + `AdminMiddleware` (`403` for non-admins).
- **Sessions & Cookies:** `trailcart_session`, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, 2-hour idle timeout, `session_regenerate_id(true)` on login, proxy-aware `Secure` flag only for configured `TRUSTED_PROXIES`.
- **CSRF & XSS:** `random_bytes(32)` + `hash_equals()` tokens returning HTTP `419` (JSON on `/api/*`); `e()` escaping server-side; zero `innerHTML`/`outerHTML`/`eval` in JS; hex-escaped JSON-LD and GA4 payloads.
- **SQLi & Integrity:** Prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`, exact integer-paise math, server-side pricing/stock validation, `CHECK` constraints, and InnoDB row locking.
- **Headers & CSP:** Removes `X-Powered-By`, sets `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS over confirmed HTTPS (no `includeSubDomains`/`preload`), strict `script-src` (no CDN, no `'unsafe-inline'`), and `style-src` `'unsafe-inline'` scoped strictly to `/checkout` and `/orders/*` for Razorpay Checkout modal compatibility.
- **Error Handling:** Global `ErrorHandler` hides stack traces and redacts configured secrets when `APP_DEBUG=false`.

---

## Deployment Requirements

Full checklist in **[docs/PRODUCTION_READINESS_AUDIT.md](docs/PRODUCTION_READINESS_AUDIT.md)**. Minimum requirements:
- **PHP 8.2+** (CLI + FPM/Apache) with all listed extensions
- **MySQL 8.0.1+** (InnoDB, `utf8mb4_unicode_ci`)
- Document root pointed exclusively at **`public/`** (Apache `mod_rewrite` + `AllowOverride All`, or equivalent Nginx rules)
- Valid **HTTPS/TLS**, outbound HTTPS to `api.razorpay.com:443`, and a public webhook endpoint with no anti-bot/JS challenge
- **Scheduled CLI cron** running `php scripts/expire_reservations.php` every 1–5 minutes
- Writable `storage/logs/` and `storage/cache/` (with log rotation)
- Persistent sessions (local FS on single VPS; Redis/DB for multi-node/ephemeral containers)

*(Evaluated InfinityFree Free hosting does not provide SSH, cron jobs, or unrestricted webhook delivery and is unsuitable for TrailCart.)*

---

## Current Limitations

- **Razorpay live gateway not verified:** Integration is implemented and mock-tested only; no real `rzp_test_` transactions or webhooks have been executed, and `rzp_live_` mode is intentionally disabled.
- **GitHub Actions CI not yet run remotely:** `.github/workflows/ci.yml` is committed and validated locally, awaiting its first push run on GitHub's `ubuntu-latest` runner.
- **Hosting deployment not yet completed:** No CD workflow or production deployment is configured.
- **Scheduled CLI expiry required:** Unpaid checkout stock reservations are released by `scripts/expire_reservations.php`, which requires cron/Task Scheduler on the host.
- **Forward-only migrations & file sessions:** No automated rollback (`down`) migrations or `GET_LOCK()` migration guard yet; sessions use PHP's file handler by default.
- **External fonts & scoped Razorpay style CSP:** Google Fonts load externally; `style-src 'unsafe-inline'` remains scoped to `/checkout` and `/orders/*` pending live Razorpay modal verification.

---

## Future Enhancements

- Verify end-to-end Razorpay TEST mode payments and webhooks in a staging environment
- Add Redis/MySQL-backed session storage for horizontal scaling
- Add advisory `GET_LOCK()` concurrency guard to `MigrationRunner`
- Add refund/dispute workflows and email notifications (order confirmation, shipping updates)
- Add product search, category filtering, and admin variant management UI
- Self-host fonts and add automated browser E2E checks in CI

---

## Documentation Index

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — MVC layers, request lifecycle, and flow diagrams
- [docs/DATABASE_DESIGN.md](docs/DATABASE_DESIGN.md) — Schema ER diagram, constraints, indexes, and lifecycles
- [docs/DATABASE_MIGRATIONS.md](docs/DATABASE_MIGRATIONS.md) — Portable CLI migration runner & managed hosting setup
- [docs/PAYMENT_TESTING_GUIDE.md](docs/PAYMENT_TESTING_GUIDE.md) — Mocked vs live Razorpay TEST verification guide
- [docs/FRONTEND_BUILD.md](docs/FRONTEND_BUILD.md) — Tailwind CSS v3 build pipeline & CSP tightening
- [docs/PRODUCTION_READINESS_AUDIT.md](docs/PRODUCTION_READINESS_AUDIT.md) — Readiness audit & hosting checklist
- [docs/PRODUCTION_HARDENING_VALIDATION.md](docs/PRODUCTION_HARDENING_VALIDATION.md) — Step 9B hardening validation report
- [docs/FINAL_BROWSER_VERIFICATION.md](docs/FINAL_BROWSER_VERIFICATION.md) — Post-Step 9D browser QA & `BUG-01` fix report
