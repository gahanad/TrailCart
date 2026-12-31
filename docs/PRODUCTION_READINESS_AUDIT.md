# TrailCart — Production Readiness Audit

**Audit Date:** 2026-12-31  
**Project:** TrailCart (`d:\GAHANA\Projects\E-commerce_website_Gaamie\trailcart`)  
**Stack:** PHP 8.2+, MySQL 8.0+ (InnoDB / `utf8mb4_unicode_ci`), PDO, Composer (custom MVC), ES6+ JS, Fetch API, Tailwind CSS (CDN), Razorpay REST API v1 (TEST-mode implemented, mock-tested only)  
**Audit Scope:** Read-only code, config, security, database, payment, background-task, and hosting audit. No application code, migrations, or database records were modified.

---

## Executive Summary

**Overall Status: READY FOR STAGING / TEST-MODE DEPLOYMENT (NOT YET LIVE PAYMENTS)** — All Step 9B infrastructure blockers (global uncaught exception handler, centralized `Env` loader with `getenv()` precedence, trusted reverse-proxy HTTPS detection, opt-in HTTP→HTTPS redirect, and conditional HSTS) are fixed and verified (**303/303** automated assertions passed). Remaining blockers before **real-money production launch** are real Razorpay TEST/live verification and compiled CSS/CSP tightening.

---

## 1. Environment Configuration

| Check | Status | Evidence / Notes |
| --- | --- | --- |
| Centralized configuration | PASS | Dedicated closure-scoped files: `config/app.php`, `config/database.php`, `config/razorpay.php`, `config/analytics.php`. |
| Runs without `localhost` assumptions | PASS (config) | `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `RAZORPAY_*`, and `GA4_MEASUREMENT_ID` are environment-driven. `SeoService` bases canonical URLs and sitemap entries on `APP_URL`. |
| Debug mode toggleable | PASS | `config/app.php` defaults `APP_ENV=production` and `APP_DEBUG=false`. `public/index.php` sets `display_errors=0` and suppresses `E_DEPRECATED`/`E_STRICT` when `APP_DEBUG` is `false`. |
| `.env` outside `public/` | PASS | `.env` is loaded from `dirname(__DIR__)` (project root, above `public/`). `public/.htaccess` also denies dotfiles and `*.env`/`*.sql`/`*.log`/`*.json`/`*.lock`/`*.yml` via `<FilesMatch>`. |
| Secrets excluded from Git | PASS | `.gitignore` ignores `.env`, `.env.*` (except `.env.example`), `/vendor/`, `composer.phar`, and `/storage/logs/*`. `git ls-files` confirms only `.env.example` is tracked. |
| OS environment fallback consistency | **PASS (Fixed in 9B)** | All configs (`config/app.php`, `config/database.php`, `config/razorpay.php`, `config/analytics.php`) now read via `TrailCart\Core\Env::get()` with precedence: `getenv()` → `$_ENV` → `$_SERVER` → default. |
| `.env` lookup consistency | **PASS (Fixed in 9B)** | `public/index.php`, `scripts/create_admin.php`, and `scripts/expire_reservations.php` all call `Env::load($basePath)` (loading only `<projectRoot>/.env` when present). |
| Missing configuration fails safely | **PASS (Fixed in 9B)** | Missing `RAZORPAY_*` and `GA4_MEASUREMENT_ID` disable features gracefully; missing or invalid `DB_*` credentials are caught by `ErrorHandler` and return a generic HTTP `500` page with zero stack traces or credentials when `APP_DEBUG=false`. |

---

## 2. PHP Application & Web Root

| Check | Status | Evidence / Notes |
| --- | --- | --- |
| `public/` as sole document root | PASS | Front controller (`public/index.php`), `.htaccess`, `robots.txt`, and static assets live inside `public/`. |
| Direct HTTP blocking of non-public dirs | PASS (Apache doc root) | `app/`, `config/`, `database/`, `routes/`, `scripts/`, `storage/`, `tests/`, and `vendor/` sit above `public/`. `public/.htaccess` blocks dot-prefixed paths, `/views/`, directory listing (`Options -Indexes -MultiViews`), and sensitive extensions. Both `scripts/create_admin.php` and `scripts/expire_reservations.php` return HTTP `403` when `PHP_SAPI !== 'cli'`. View templates guard against direct execution with `if (!defined('TRAILCART_VIEW'))`. |
| Non-Apache server rules (Nginx) | **WARN** | Only Apache `public/.htaccess` is included. Deploying on Nginx requires manually adding equivalent `try_files`, dotfile, `/views/`, and sensitive-extension deny rules. |
| Production error handling (no stack traces/secrets) | **PASS (Fixed in 9B)** | `TrailCart\Core\ErrorHandler` registers a global `set_exception_handler()` in `public/index.php` and CLI scripts. When `APP_DEBUG=false`, emits clean generic HTML (`public/views/errors/500.php`) or JSON (`{"ok":false,...}`), redacts configured secrets (`DB_PASSWORD`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`), and absorbs logging failures safely. |
| Composer production autoloading | PASS | `composer validate --strict` passes. `composer dump-autoload --optimize` generates 103 classes. Production deploy should run `composer install --no-dev --optimize-autoloader --no-interaction`. |
| Production CSS pipeline | **PASS (Fixed in 9D)** | Replaced Tailwind Play CDN with local Tailwind CSS v3.4.17 build (`npm run build:css` → minified `public/assets/css/app.css`, ~24.8 KB). Zero `cdn.tailwindcss.com` references remain. See `docs/FRONTEND_BUILD.md`. |
| Per-page JS loading | PASS | Step 8 scoped `auth.js`, `products.js`, `cart.js`, and `checkout.js` via `$pageScripts`. `analytics.js` loads only when `GA4_MEASUREMENT_ID` is configured. |

---

## 3. Database

| Check | Status | Evidence / Notes |
| --- | --- | --- |
| Env-driven PDO configuration | PASS | `Database::connect()` uses `mysql:host=...;port=...;dbname=...;charset=utf8mb4` with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`, and `SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci`. |
| Prepared statements & transactions | PASS | Repositories use parameterized queries exclusively. Checkout, reservation confirmation, expiry, and admin adjustments use InnoDB transactions with `SELECT ... FOR UPDATE` (ascending ID lock order) and bounded deadlock retries (`1213`/`1205`). |
| Clean migration ordering (`001`–`006`) + seed | PASS | Verified on isolated `trailcart_test` DB in Step 9A (`tables=13, products=3, variants=6, users=0`). Development DB `trailcart` was not modified during this audit. |
| Indexes & foreign keys | PASS | Foreign keys enforce referential integrity with `ON DELETE RESTRICT`/`CASCADE` appropriately; unique constraints exist on `users.email`, `products.slug`, `product_variants.sku`, `orders.order_number`, `webhook_events(gateway, event_id)`, `stock_reservations(order_id, variant_id)`; CHECK constraint prevents `reserved_quantity > stock_quantity`. |
| Hardcoded DB name in migrations | **PASS (Fixed in 9C)** | Removed `CREATE DATABASE IF NOT EXISTS \`trailcart\`;` and `USE \`trailcart\`;` from migrations `001`–`005` and `001_seed_initial_data.sql`. All SQL runs against the database selected by the PDO connection. Verified on prefixed DB `host123_trailcart_mig_test`. |
| Migration runner & tracking table | **PASS (Fixed in 9C)** | Added `TrailCart\Core\MigrationRunner` + CLI-only `scripts/migrate.php` (`up` / `status`) backed by `schema_migrations` (`UNIQUE(migration)`). HTTP access returns `403`. Never drops or resets databases. See `docs/DATABASE_MIGRATIONS.md`. |

---

## 4. Security

| Control | Status | Evidence / Notes |
| --- | --- | --- |
| Authentication & RBAC | PASS | `AuthMiddleware` redirects guests to `/login` (with internal-path open-redirect guard); `AdminMiddleware` returns HTTP `403` for customers. Public registration hardcodes `role = customer`. Admin creation is CLI-only (`scripts/create_admin.php`). |
| Password hashing & timing protection | PASS | `password_hash($password, PASSWORD_DEFAULT)` and `password_verify()`, with a dummy hash check on unknown emails in `AuthService` to dampen timing enumeration. |
| Login rate limiting | PASS | `login_attempts` table enforces max **5 failed attempts / 15 minutes** per email + IP, returning HTTP `429` and clearing failures on success. |
| Session security | **PASS (Fixed in 9B)** | `Session.php` sets `trailcart_session`, `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `use_only_cookies=1`, 2-hour idle timeout, and `session_regenerate_id(true)` on login. `Session::isHttps()` now supports exact IPv4/IPv6 and CIDR `TRUSTED_PROXIES` for `X-Forwarded-Proto` and ignores forwarded headers from untrusted clients. |
| CSRF protection | PASS | `Csrf.php` uses `random_bytes(32)` + `hash_equals()`. `CsrfMiddleware` protects `POST`, `PUT`, `PATCH`, `DELETE` and returns HTTP `419` (JSON for `/api/*`). Webhook endpoint intentionally bypasses CSRF and uses raw-body HMAC signature verification. |
| XSS protection | PASS | Server output escaped via `e()` (`htmlspecialchars` `ENT_QUOTES | ENT_SUBSTITUTE` `UTF-8`). Automated scan confirms zero `innerHTML`, `outerHTML`, `document.write`, or `eval(` across all 5 JS files. JSON-LD and GA4 JSON tags use `JSON_HEX_TAG` flags. |
| SQL injection protection | PASS | Prepared statements with `ATTR_EMULATE_PREPARES => false` throughout repositories/services. |
| Security headers & CSP | **PASS (Tightened in 9D)** | `public/index.php` removes `X-Powered-By`, sets `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, opt-in `FORCE_HTTPS`, HSTS over confirmed HTTPS, `script-src` with **no** CDN or `'unsafe-inline'`, and `style-src` with **no** `'unsafe-inline'` on all pages except `/checkout` and `/orders/*` (scoped strictly for Razorpay Checkout modal runtime styles). |
| Payment & webhook signatures | PASS | `RazorpayGateway` computes HMAC-SHA256 using `hash_equals()` (`key_secret` for checkout callback, `webhook_secret` for exact raw request body). TLS peer/host verification enabled (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`). |

---

## 5. Payment (Razorpay)

- **Implementation:** Custom zero-dependency REST API v1 client (`app/Services/RazorpayGateway.php`) using PHP `curl` (official `razorpay/razorpay` 2.9.4 SDK was avoided because its archive contains a symlink incompatible with Windows unzip without `ext-zip`).
- **Frontend secret exposure:** **None verified.** Automated grep confirmed zero occurrences of `KEY_SECRET`, `WEBHOOK_SECRET`, or `rzp_live_` in `public/assets/js/*.js`. Only the public `RAZORPAY_KEY_ID` (`rzp_test_...`) is sent to the browser when creating/reusing a Razorpay order.
- **TEST-only guard:** `RazorpayGateway::validateApiCredentials()` **strictly rejects `rzp_live_` keys** (safe for staging/TEST; deliberate code update required before ever enabling live mode).
- **Verification status:** Implemented and **mock-tested only** (`test_step5.php` 39/39, `test_step6.php` 18/18). Real Razorpay API order creation, Checkout modal payments, payment capture retrieval, and live webhook deliveries are **UNVERIFIED**.
- See [`docs/PAYMENT_TESTING_GUIDE.md`](PAYMENT_TESTING_GUIDE.md) for the full breakdown and TEST-mode setup procedure.

---

## 6. Inventory & Background Tasks

- **Reservation model:** `stock_quantity` (physical) − `reserved_quantity` (held by active unpaid orders) = available stock (non-negative DB `CHECK` constraint). Default hold TTL: **15 minutes** (`InventoryReservationService::DEFAULT_TTL_MINUTES`).
- **Expiry script:** `scripts/expire_reservations.php`
  - **Command:** `php /path/to/trailcart/scripts/expire_reservations.php`
  - **Recommended frequency:** Every **1–5 minutes** via cron (`*/2 * * * * /usr/bin/php /path/to/trailcart/scripts/expire_reservations.php >> /path/to/trailcart/storage/logs/cron.log 2>&1`) or systemd timer.
  - **Safety:** CLI-only (`403` over HTTP), idempotent, uses `SELECT ... FOR UPDATE SKIP LOCKED` per order to prevent concurrent double-release, skips orders with verified payments, logs sanitized summary lines to `storage/logs/app.log`.
- **Late-payment policy:** If a verified payment arrives after reservation expiry, `InventoryReservationService::confirmForPaidOrder()` locks target variants in ascending ID order. If unreserved stock exists for every line item, it safely reacquires and deducts stock (`confirmed`). Otherwise, it **never** oversells below zero: it preserves the captured payment (`payment_status = 'paid'`) and sets `order_status = 'manual_resolution'`.
- **Other CLI scripts:** `scripts/create_admin.php` (one-time interactive CLI setup, no cron needed).
- **Hosting requirement:** Host **must** provide CLI PHP (`php`) and scheduled task execution (cron or systemd timer). **Hosts without cron/SSH (such as InfinityFree Free) cannot automatically expire unpaid reservations**, causing stock to remain locked indefinitely on abandoned checkouts.

---

## 7. Deployment & Hosting Requirements

| Requirement | Specification |
| --- | --- |
| PHP version | **PHP 8.2+** (CLI + FPM/Apache module) |
| Required PHP extensions | `pdo`, `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`, `bcmath`, `ctype`, `xml`, `dom`, `simplexml` |
| MySQL version | **MySQL 8.0+** with **InnoDB** (`FOR UPDATE SKIP LOCKED` requires MySQL 8.0.1+) and `utf8mb4_unicode_ci` |
| Web document root | Configurable to **`trailcart/public/`** (Apache with `mod_rewrite` + `AllowOverride All`, or Nginx with equivalent rules) |
| HTTPS / TLS | Valid SSL/TLS certificate with HTTP → HTTPS redirect and HSTS header |
| Reverse-proxy awareness | If behind Cloudflare/ALB/Nginx proxy, update `Session::isHttps()` to trust `X-Forwarded-Proto` from known proxies |
| Writable storage | `storage/logs/` writable by web server & cron PHP user (plus log rotation); `storage/cache/` writable |
| Outbound HTTPS access | Server must reach `https://api.razorpay.com:443` (and `https://www.google-analytics.com` if GA4 is enabled) with valid CA bundle (`CURLOPT_SSL_VERIFYPEER=true`) |
| Scheduled tasks (cron) | Cron / systemd timer running `php scripts/expire_reservations.php` every 1–5 minutes |
| Webhook endpoint support | Public HTTPS `POST /api/webhooks/razorpay` accepting raw JSON body + `X-Razorpay-Signature` header **without** browser/JS/bot challenges (e.g. Cloudflare/InfinityFree anti-bot challenges block gateway webhooks!) |
| Session storage | Persistent local filesystem for single-node VPS; **Redis or DB-backed session handler** required if scaling horizontally or running ephemeral containers |

> **Hosting note:** InfinityFree Free hosting was previously evaluated and lacks SSH, cron jobs, and unrestricted webhook/outbound API support — it does **not** meet these requirements.

---

## 8. Prioritized Findings & Blockers

### Resolved in Step 9B
- ~~No global uncaught-exception handler~~ → Fixed (`app/Core/ErrorHandler.php` + `public/views/errors/500.php`).
- ~~No reverse-proxy HTTPS detection~~ → Fixed (`Session::isHttps()` with `TRUSTED_PROXIES` IP/CIDR allowlist).
- ~~No HTTP → HTTPS redirect or HSTS header~~ → Fixed (`FORCE_HTTPS` opt-in redirect + `Strict-Transport-Security: max-age=31536000` over confirmed HTTPS).
- ~~Inconsistent `getenv()` / `.env` loading~~ → Fixed (`app/Core/Env.php` used by all `config/*.php`, `public/index.php`, and `scripts/*.php`).

### Remaining Critical Blockers (Before Real-Money Live Launch)
1. **No real Razorpay gateway verification** (TEST mode not yet verified; live `rzp_live_` keys intentionally blocked in `RazorpayGateway`).
2. **Real-world HTTPS deployment & HSTS verification** pending staging/production hosting.

### Recommended Hardening (Before or Shortly After Launch)
1. Visually spot-check rendered pages in a browser against the newly compiled `public/assets/css/app.css`.
2. Move sessions to Redis or MySQL before multi-node/container deployment, and configure log rotation for `storage/logs/app.log`.
3. Provide an Nginx configuration template alongside `public/.htaccess`.
4. Complete a real run of GitHub Actions CI (`ubuntu-latest`) after pushing Steps 9A–9D.
5. Add optional `GET_LOCK()` concurrency guard to `MigrationRunner` if automated multi-runner deploys are adopted later.
