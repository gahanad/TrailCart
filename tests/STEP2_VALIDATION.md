# TrailCart — Step 2 Validation Report

**Date:** 2026-12-31  
**PHP Version:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  
**MySQL Version:** MySQL Server 8.0.35 (`MySQL80` service running)  
**Test Suite Result:** **45 passed, 0 failed** (after fixing one real variable-scoping bug found during testing; details below)

> Every result below reflects commands actually executed. No credentials are printed or recorded.

## Summary

| Area | Checks | Status |
| --- | --- | --- |
| Migration `002_create_auth_rate_limits.sql` | Table creation (`InnoDB`, `utf8mb4_unicode_ci`), `EXPLAIN` index usage | **PASS (2/2)** |
| Autoload & PHP syntax (`php -l`) | `composer dump-autoload --optimize` (71 classes), 24 PHP files linted | **PASS** |
| Security headers & cookie flags | `X-Frame-Options: DENY`, `nosniff`, `CSP`, `Referrer-Policy`, `X-Powered-By` removed, `trailcart_session` cookie (`HttpOnly`, `SameSite=Lax`) | **PASS (9/9)** |
| Direct access guards | `/views/admin/dashboard.php` → `403`, HTTP access to `scripts/create_admin.php` → `403` | **PASS (2/2)** |
| Registration | Form + CSRF, invalid CSRF (`419`), invalid email (`422`), mismatched confirmation (`422`), short password (`422`), valid registration (`302`), forced `role=customer` despite `POST role=admin`, `password_verify()`, duplicate email (`422`) | **PASS (9/9)** |
| Admin CLI script (`scripts/create_admin.php`) | Creates `role=admin` with hashed password, rejects duplicate email | **PASS (3/3)** |
| Login, session regeneration, RBAC & logout | Guest `/admin` → `302 /login`, login form + CSRF, invalid CSRF (`419`), wrong password & unknown email identical generic error (`401`), customer login (`302 /`), session ID regenerated, customer `/admin` → `403`, `GET /logout` → `404` (session preserved), invalid CSRF `POST /logout` → `419`, valid `POST /logout` destroys session, admin login (`302 /admin`), admin `/admin` → `200` (`Welcome to TrailCart Admin`), inactive user blocked (`401`) | **PASS (15/15)** |
| Login rate limiting | 5 failures return `401`, 6th attempt with correct password blocked (`429`), successful login resets prior failures & logs `successful=1` | **PASS (3/3)** |
| Cleanup verification | Synthetic test rows deleted (`users=0`, `login_attempts=0`) | **PASS (1/1)** |

## Real Bug Found & Fixed During Testing

During the first run of `test_step2.php` (42 passed, 3 failed), `scripts/create_admin.php` created an admin account whose stored bcrypt hash failed `password_verify()` against the submitted admin password.

- **Root cause:** `scripts/create_admin.php` ran `require $basePath . '/config/database.php'` in global scope, and `config/database.php` assigned `$password = $_ENV['DB_PASSWORD']`, overwriting the CLI script's `$password` variable immediately before calling `password_hash($password, PASSWORD_DEFAULT)`.
- **Fix applied:**
  1. Wrapped `config/database.php` and `config/app.php` in immediately-invoked closures (`return (static function (): array { ... })();`) so config files never leak variables into the caller's scope.
  2. Renamed the CLI script's variable to `$adminPassword`.
- **Re-test result:** Re-ran `php -l` on all 3 edited files (0 errors) and re-ran `test_step2.php` → **45/45 passed, 0 failed**.

## Detailed Check Results

### 1. Migration & Index Verification
- `login_attempts` created with `ENGINE=InnoDB` and `TABLE_COLLATION=utf8mb4_unicode_ci`.
- `EXPLAIN` on rate-limit lookup (`WHERE email = ? AND ip_address = ? AND successful = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)`) selected `idx_login_attempts_email_ip_success_time`.

### 2. HTTP & Session Security Headers
- `GET /` returned `200 OK` containing `Welcome to TrailCart`.
- Verified response headers:
  - `X-Frame-Options: DENY`
  - `X-Content-Type-Options: nosniff`
  - `Content-Security-Policy` present
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `X-Powered-By` absent
- Verified `Set-Cookie` for `trailcart_session` includes `HttpOnly` and `SameSite=Lax`. *(Note: `Secure` cookie flag activates automatically when HTTPS / port 443 is used; local tests ran over HTTP `127.0.0.1`.)*

### 3. Authorization & Direct Access Guards
- `GET /views/admin/dashboard.php` → `403` (`TRAILCART_VIEW` constant guard in view templates; `.htaccess` also blocks `^views(/|$)` under Apache).
- `GET /` served via `scripts/create_admin.php` (HTTP SAPI) → `403` (`PHP_SAPI !== 'cli'`).
- Guest `GET /admin` → `302` to `/login`.
- Customer `GET /admin` → `403 Forbidden`.
- Admin `GET /admin` → `200 OK` displaying `Welcome to TrailCart Admin`.
- `GET /logout` → `404` (customer remains authenticated).
- `POST /logout` with invalid CSRF → `419` (customer remains authenticated).
- `POST /logout` with valid CSRF → `302` to `/` (session destroyed, cookie cleared).

### 4. Registration, Login & Rate Limiting
- `POST /register` ignores browser-submitted `role=admin` and enforces `role='customer'`.
- Duplicate email, invalid email, short password (<8), and mismatched confirmation all returned `422`.
- Invalid CSRF on `/register`, `/login`, and `/logout` all returned `419`.
- Wrong password, unknown email, and inactive account (`is_active = 0`) all returned `401` with the identical generic error `Invalid email or password.`.
- Session cookie value changed on successful login (`session_regenerate_id(true)`).
- First 5 failed login attempts returned `401`; 6th attempt with the **correct** password returned `429` (`Too many failed login attempts. Please wait 15 minutes and try again.`).
- Customer's earlier failed attempt was deleted and replaced with `successful = 1` upon valid login.

### 5. Post-Test State
- `users`: `0` rows
- `login_attempts`: `0` rows
- Step 1 seeded catalog (`products`: `3`, `product_variants`: `6`) untouched.

## Testing Notes & Known Limitations
- **`.env` location:** Local `.env` still resides at `D:\GAHANA\Projects\E-commerce_website_Gaamie\.env` (parent of `trailcart/`). Automated HTTP tests used a temporary scratch `auto_prepend_file` to load it without modifying `public/index.php`. Move or copy `.env` into `trailcart/.env` before running the web app directly.
- **Tailwind CDN & CSP:** Because no frontend build pipeline exists yet, `layouts/main.php` loads Tailwind via CDN and Google Fonts; CSP currently allows `'unsafe-inline'` for `script-src`/`style-src`. Switching to compiled local Tailwind CSS in a future step will allow removing `'unsafe-inline'` and external CDN script origins.
- **Interactive password masking on Windows:** `scripts/create_admin.php` uses PowerShell `Read-Host -AsSecureString` when run in an interactive Windows TTY and `stty -echo` on Unix. Automated tests executed the non-TTY piped `STDIN` path; manual interactive TTY verification was not automated.
- **Apache `.htaccess` rule:** The `^views(/|$)` block rule was added to `public/.htaccess`; Apache itself was not started during this test run (HTTP tests used PHP's built-in server).
- **Rate-limit scope:** Rate limiting tracks `(email, ip_address)` within a 15-minute window to prevent remote attackers from DoS-locking legitimate users out from other IPs. Distributed attacks across many IPs against one account can be further mitigated with global per-email or IP-wide thresholds if required later.
