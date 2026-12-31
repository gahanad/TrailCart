# TrailCart — InfinityFree Free Hosting Deployment Audit

**Audit Date:** 2026-12-31<br>
**Target Host:** InfinityFree Free Hosting (read-only audit; nothing uploaded, no code or `.env` modified)<br>
**Target Runtime:** PHP 8.4, MySQL 8.4-compatible hosting<br>
**Target Database Details (no password stored here):**
- `DB_HOST`: `sql212.infinityfree.com`
- `DB_PORT`: `3306`
- `DB_DATABASE`: `if0_43812333_trailcart`
- `DB_USERNAME`: `if0_43812333`
- `DB_PASSWORD`: *(supplied privately via hosting `.env` — never committed to Git or docs)*

---

## Executive Verdict

**COMPATIBLE AS A SHOWCASE / DEMO STOREFRONT WITH SIGNIFICANT LIMITATIONS — NOT SUITABLE FOR FULL PRODUCTION E-COMMERCE.**

TrailCart's core MVC storefront, authentication, catalogue, cart, admin dashboard, and local CSS/JS assets can run on InfinityFree PHP 8.4 + MySQL 8.4-compatible hosting **after** adapting the fixed `htdocs/` upload layout and resolving one minor PHP 8.4 deprecation (`E_STRICT` in `public/index.php`). However, InfinityFree's free-tier platform restrictions **block** SSH/CLI scripts, cron jobs (reservation auto-expiry), and automated external webhooks (`POST /api/webhooks/razorpay`).

---

## 1. PHP 8.4 Compatibility Audit

Static code inspection across `app/`, `config/`, `public/`, and `scripts/` found:

| Finding | Location | Severity | Details |
| --- | --- | --- | --- |
| **`E_STRICT` constant deprecated in PHP 8.4** | `public/index.php:56` | Low (deprecation) | `error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);` triggers `Deprecated: Constant E_STRICT is deprecated` on PHP 8.4. Fix when ready: remove `& ~E_STRICT` (keep `error_reporting(E_ALL & ~E_DEPRECATED);`). |
| Implicitly nullable parameter types | Checked across all PHP files | **PASS** | Only `Session::get(string $key, mixed $default = null)` and `Session::getFlash(string $key, mixed $default = null)` appear — `mixed` already includes `null`, so both are **valid** in PHP 8.4. |
| `curl_close()` usage | `RazorpayGateway.php:202,214` | OK on 8.4 | Deprecated in PHP 8.5, not PHP 8.4. |
| Other PHP 8.4 deprecations (`fputcsv`, `fgetcsv`, `str_getcsv`, `xml_set_object`, `mysqli_ping`, `session_set_save_handler`, `${var}`) | Checked across all PHP files | **PASS** | None used in TrailCart. |
| Composer runtime compatibility | `composer.lock` | **PASS** | All 6 runtime packages (`vlucas/phpdotenv` v5.8.1, `graham-campbell/result-type` v1.2.0, `phpoption/phpoption` 1.10.0, `symfony/polyfill-ctype` v1.37.0, `symfony/polyfill-mbstring` v1.44.1, `symfony/polyfill-php80` v1.43.0) declare `php: ^7.2.5 \|\| ^8.0` / `>=7.2`. |

**Runtime verification note:** Local testing ran on **PHP 8.2.12**; live PHP 8.4 execution has **not** yet been tested locally.

---

## 2. Required PHP Extensions Audit

| Extension / Function | Where Used | Required? | Typical Availability on Shared Hosting |
| --- | --- | :---: | --- |
| `pdo` & `pdo_mysql` | All repositories & `Database.php` | **Yes** | Standard |
| `json` (`json_encode`/`json_decode`) | Cart/Checkout/Payment APIs, JSON-LD, GA4 | **Yes** | Standard (built-in since PHP 8.0) |
| `mbstring` (`mb_strlen`/`mb_substr`/`mb_strrpos`) | `AuthService`, `Product`, `SeoService` | **Yes** | Standard (+ polyfilled by `symfony/polyfill-mbstring`) |
| `ctype` (`ctype_digit`) | Route ID/page parsing | **Yes** | Standard (+ polyfilled by `symfony/polyfill-ctype`) |
| `pcre` | `vlucas/phpdotenv`, regex guards | **Yes** | Built-in |
| `filter` (`filter_var`) | Email/bool validation | **Yes** | Built-in |
| `hash` (`hash_hmac`, `hash_equals`) | CSRF & Razorpay HMAC-SHA256 | **Yes** | Built-in |
| `openssl` / CSPRNG (`random_bytes`) | Session/CSRF tokens, HTTPS cURL | **Yes** | Standard |
| `session` | `Session.php` | **Yes** | Standard |
| `curl` (`curl_init`) | `RazorpayGateway.php` outbound REST API | Only for Razorpay | Often available, **outbound calls may be restricted/rate-limited on free tier — unverified** |
| `gd` / `imagick` / `zip` / `bcmath` / `exif` | Not required at runtime | **No** | Not needed (TrailCart uses integer-paise arithmetic and zero server-side image encoding) |

No unavailable PHP extension is strictly required for storefront, auth, cart, checkout order creation, or admin operations.

---

## 3. Composer Production Dependency Verification

Executed locally (`composer validate --strict` + `composer install --no-dev --optimize-autoloader --dry-run`):
- `./composer.json is valid` (exit `0`).
- Zero dev dependencies exist; **6 production packages** are locked.
- Because InfinityFree provides **no SSH or Composer CLI**, you must build `vendor/` locally using:
  ```powershell
  composer install --no-dev --optimize-autoloader --no-interaction
  ```
  and upload the generated `vendor/` directory via FTP (e.g. FileZilla).

---

## 4. Document Root & Upload Structure (`htdocs/` Constraint)

### Critical Structural Finding
InfinityFree **fixes** the web document root to `/htdocs/` and does **not** let you change it to `/htdocs/public/`.<br>
In addition, TrailCart assumes the following literal directory layout:
- `public/index.php:39` → `$basePath = dirname(__DIR__);`
- `app/Core/Controller.php:24` → `dirname(__DIR__, 2) . '/public/views'`
- `app/Services/MediaService.php:42` → `dirname(__DIR__, 2) . '/public'`

Uploading only `public/*` into `htdocs/` **will fail** with `Views directory not found` because the folder is named `htdocs/`, not `public/`.

### Recommended Safe Upload Layout for InfinityFree
Keep the project folder intact **inside `htdocs/`** (preserving `public/` as its own subfolder!) and place a strict **root `htdocs/.htaccess`** (to be created during the deployment step — not created in this audit) that:
1. Denies **all** direct HTTP access to `app/`, `config/`, `database/`, `routes/`, `scripts/`, `storage/`, `tests/`, `vendor/`, `docs/`, `resources/`, `.env`, `composer.*`, `package*.json`, and `*.md`.
2. Rewrites static asset requests (`/assets/...`, `/robots.txt`) internally to `public/$1`.
3. Rewrites all other application requests internally to `public/index.php`.

*(Alternative: if your specific InfinityFree account allows FTP folders **outside** `htdocs/` AND `open_basedir` permits PHP to include them, place the app outside `htdocs/` and keep only a thin `htdocs/index.php` shim — however, InfinityFree's `open_basedir` normally restricts access outside `htdocs/`, so verify before assuming it works.)*

### Exact File List

**MUST UPLOAD (into `htdocs/`):**
- `app/` *(all PHP source files)*
- `config/` *(all config PHP files)*
- `public/` *(entire directory including `public/index.php`, `public/.htaccess`, `public/robots.txt`, `public/views/`, `public/assets/css/app.css`, `public/assets/js/`, `public/assets/images/`)*
- `routes/web.php`
- `storage/cache/.gitkeep` and `storage/logs/.gitkeep` *(ensure writable permissions)*
- `vendor/` *(generated locally via `composer install --no-dev --optimize-autoloader`)*
- `.env` *(created directly on host with InfinityFree DB credentials — **never** upload your local dev `.env` or commit it)*
- Root `htdocs/.htaccess` *(deployment-only protection + rewrite bridge — to be added in the deployment phase)*

**MUST NOT UPLOAD (keep outside host / excluded from public access):**
- Local `.env` (contains local dev credentials)
- `.git/` and `.github/`
- `node_modules/`, `package.json`, `package-lock.json`, `tailwind.config.js`, `resources/` *(CSS is already compiled in `public/assets/css/app.css`)*
- `tests/` *(contains integration scripts and test workers)*
- `scripts/` *(CLI-only scripts — InfinityFree has no SSH/CLI PHP)*
- `database/` *(import SQL via phpMyAdmin instead; do not leave `.sql` files on the web server)*
- `docs/`, `README.md`, `composer.json`, `composer.lock`, `composer.phar`
- Local `storage/logs/app.log`

*(If using the inside-`htdocs/` layout, every non-`public/` directory listed under MUST UPLOAD above MUST be blocked by `htdocs/.htaccess` and verified to return HTTP `403` directly in the browser immediately after upload!)*

---

## 5. Production `.env` Template (Create on Host Only — Do Not Commit)

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<your-infinityfree-domain>
FORCE_HTTPS=true
TRUSTED_PROXIES=

DB_HOST=sql212.infinityfree.com
DB_PORT=3306
DB_DATABASE=if0_43812333_trailcart
DB_USERNAME=if0_43812333
DB_PASSWORD=<supplied-by-infinityfree-control-panel>

RAZORPAY_KEY_ID=
RAZORPAY_KEY_SECRET=
RAZORPAY_WEBHOOK_SECRET=

GA4_MEASUREMENT_ID=
```

*(Verify whether your InfinityFree HTTPS setup sets `$_SERVER['HTTPS'] = 'on'` or `X-Forwarded-Proto: https` before turning on `FORCE_HTTPS=true`, to avoid redirect loops.)*

---

## 6. Database Import Plan (phpMyAdmin)

Because InfinityFree does **not** provide SSH/CLI PHP, `scripts/migrate.php` cannot run on the host. Use phpMyAdmin instead:

1. **Log in to phpMyAdmin** from the InfinityFree control panel and select **`if0_43812333_trailcart`**.
2. **Verify exact server version first** (run in SQL tab):
   ```sql
   SELECT VERSION();
   ```
   Confirm whether the server genuinely supports MySQL 8.0+ features (`CHECK` constraints, `JSON` columns, `FOR UPDATE SKIP LOCKED`).
3. **Import migrations strictly in order** (SQL tab → Import, one file at a time):
   1. `database/migrations/001_create_initial_schema.sql`
   2. `database/migrations/002_create_auth_rate_limits.sql`
   3. `database/migrations/003_add_checkout_snapshot_columns.sql`
   4. `database/migrations/004_update_reservations_and_order_statuses.sql`
   5. `database/migrations/005_create_admin_audit_logs.sql`
   6. `database/migrations/006_add_ga4_purchase_tracking.sql`
   *(All 6 files are now database-name agnostic — zero `USE trailcart;` statements remain!)*
4. **Create and populate `schema_migrations`** (keeps tracker consistent with future migrations):
   ```sql
   CREATE TABLE IF NOT EXISTS `schema_migrations` (
       `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
       `migration` VARCHAR(255) NOT NULL,
       `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
       PRIMARY KEY (`id`),
       UNIQUE KEY `uq_schema_migrations_migration` (`migration`)
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

   INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES
       ('001_create_initial_schema.sql'),
       ('002_create_auth_rate_limits.sql'),
       ('003_add_checkout_snapshot_columns.sql'),
       ('004_update_reservations_and_order_statuses.sql'),
       ('005_create_admin_audit_logs.sql'),
       ('006_add_ga4_purchase_tracking.sql');
   ```
5. **Import starter catalog seed (once):**
   - `database/seeds/001_seed_initial_data.sql`
6. **Create the first admin account safely (without SSH):**
   - Locally run:
     ```powershell
     C:\xampp\php\php.exe -r "echo password_hash('YourStrongUniquePassword!', PASSWORD_DEFAULT) . PHP_EOL;"
     ```
   - In phpMyAdmin SQL tab on `if0_43812333_trailcart`, run a one-time `INSERT INTO users (name, email, password, role, is_active) VALUES ('TrailCart Admin', 'you@example.com', '<paste-bcrypt-hash>', 'admin', 1);`.
   - **Never** save the password or hash in Git or project files.

---

## 7. InfinityFree Incompatibilities & Known Limitations

| Limitation | Impact on TrailCart | Mitigation / Note |
| --- | --- | --- |
| **No SSH / CLI PHP** | Cannot run `scripts/migrate.php`, `scripts/create_admin.php`, or `scripts/expire_reservations.php` | Import SQL & create admin via phpMyAdmin; **cannot** auto-expire abandoned checkout reservations |
| **No Cron Jobs (PHP CLI)** | Unpaid 15-min stock holds remain `reserved_quantity` indefinitely if a customer abandons checkout | Admin can manually cancel unpaid `pending` orders from `/admin/orders/{id}` (releases reservation safely) |
| **Anti-bot JS/Cookie Challenge (`__test`)** | External server-to-server HTTP requests (including **Razorpay webhooks** `POST /api/webhooks/razorpay` and search engine bots crawling `/sitemap.xml` / `/robots.txt`) can be blocked by InfinityFree's JavaScript challenge | Keep site as demo/TEST storefront; do **not** rely on live webhooks on InfinityFree free tier |
| **Fixed `htdocs/` document root + `open_basedir`** | Cannot point doc root directly to `public/` | Must deploy inside `htdocs/` with strict root `.htaccess` denying all non-`public/` folders (verify `403` on `/.env`, `/app/`, `/config/`, `/vendor/` immediately after upload!) |
| **Unverified outbound cURL** | Free shared hosts may restrict or throttle outbound HTTPS calls to `api.razorpay.com` | Test connectivity before relying on Razorpay TEST mode on InfinityFree |
| **PHP 8.4 `E_STRICT` deprecation** | `public/index.php:56` emits a deprecation notice on PHP 8.4 | Remove `& ~E_STRICT` before deployment |
| **Live payments disabled** | `RazorpayGateway` intentionally rejects `rzp_live_` keys | Keep `RAZORPAY_*` empty (demo catalog/cart/admin) or TEST-only |
| **Free MySQL server version verification** | `001`–`006` use `CHECK`, `JSON`, and `StockReservationRepository` uses `FOR UPDATE SKIP LOCKED` | Confirm exact version via `SELECT VERSION();` in phpMyAdmin before importing |
| **File-based sessions & inode/hit limits** | Shared `/tmp` or host session dir, daily hit limits, FTP upload size limits | Acceptable only for low-traffic portfolio demos |

---

## 8. Recommended Pre-Deploy Changes (When You Approve Moving to Deployment)
1. Remove `& ~E_STRICT` from `public/index.php:56` (PHP 8.4 cleanliness).
2. Add an InfinityFree-specific deployment-only `htdocs/.htaccess` template (not overwriting `public/.htaccess`) that protects non-`public/` directories and routes traffic internally to `public/`.
3. Immediately after uploading, probe `/.env`, `/app/Core/Env.php`, `/config/database.php`, `/vendor/autoload.php`, and `/storage/logs/app.log` in a browser and confirm **every single one returns HTTP `403` (never `200`)**.
4. For real production e-commerce (cron expiry + reliable webhooks + SSH + Composer + Redis + custom doc root), migrate to a VPS or PHP 8.2+/8.4 PaaS with MySQL 8.0+.
