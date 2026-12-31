# Step 9A Validation Report — Continuous Integration (GitHub Actions)

**Date:** 2026-12-31  
**Project:** TrailCart (`d:\GAHANA\Projects\E-commerce_website_Gaamie\trailcart`)  
**PHP (local validation):** `C:\xampp\php\php.exe` (8.2.12)  
**MySQL (local validation):** 8.0.35 (isolated disposable database `trailcart_test`, dropped after run)  
**Scope:** CI only (hosting-provider independent; no CD/deployment workflow created; production DB config untouched)

## 1. Workflow Configuration

Created [`.github/workflows/ci.yml`](../.github/workflows/ci.yml):
- **Triggers:** `push` to `'**'` (covers `main` and all feature branches) and `pull_request` targeting `main`.
- **Runner:** `ubuntu-latest` with least-privilege `permissions: contents: read` and per-ref `concurrency` cancellation.
- **Services:** Disposable `mysql:8.0` service container (`trailcart_test`, health-checked via `mysqladmin ping`).
- **Toolchain:** PHP 8.2 (`pdo`, `pdo_mysql`, `curl`, `mbstring`, `json`, `openssl`, `bcmath`, `ctype`, `xml`, `dom`, `simplexml`), Composer v2 (cached by `composer.lock`), Node.js 20.
- **Secrets:** None required or committed. No `.env` file committed. `RAZORPAY_*` and `GA4_MEASUREMENT_ID` remain empty strings in CI.

## 2. Static & Dependency Validation Results

| Check | Result |
| --- | --- |
| `composer validate --strict` | `./composer.json is valid` (exit 0) |
| `composer dump-autoload --optimize` | Generated optimized autoload files containing **103 classes** (exit 0) |
| `php -l` (all non-vendor `.php` files) | **87 passed, 0 failed** (re-lint verified after final test-harness edits) |
| `node --check public/assets/js/*.js` | **5/5 exit 0** (`analytics.js`, `auth.js`, `cart.js`, `checkout.js`, `products.js`) |

## 3. Isolated Database Setup (`trailcart_test`)

`tests/integration/setup_test_db.php` executed cleanly from scratch without touching `trailcart` or modifying production SQL files:
- `001_create_initial_schema.sql` (10 statements)
- `002_create_auth_rate_limits.sql` (1 statement)
- `003_add_checkout_snapshot_columns.sql` (2 statements)
- `004_update_reservations_and_order_statuses.sql` (2 statements)
- `005_create_admin_audit_logs.sql` (2 statements)
- `006_add_ga4_purchase_tracking.sql` (1 statement)
- `001_seed_initial_data.sql` (2 statements)
- Result: `tables=13, products=3, variants=6, users=0` (`EXIT=0`). Dropped cleanly after test run.

## 4. Integration Test Results by Step (`trailcart_test`)

| Suite | Passed | Failed | Exit Code |
| --- | ---: | ---: | ---: |
| `tests/integration/test_step2.php` (Auth, CSRF, Rate Limit, RBAC, CLI script) | 46 | 0 | 0 |
| `tests/integration/test_step3.php` (Catalogue, PDP, Variants, Admin CRUD) | 39 | 0 | 0 |
| `tests/integration/test_step4.php` (Shopping Cart API & Validation) | 38 | 0 | 0 |
| `tests/integration/test_step5.php` (Checkout, Razorpay Mocks, HMAC & Webhooks) | 39 | 0 | 0 |
| `tests/integration/test_step6.php` (Reservations, Concurrency & Expiry) | 18 | 0 | 0 |
| `tests/integration/test_step7.php` (Admin Orders, Inventory & Monitoring) | 37 | 0 | 0 |
| `tests/integration/test_step8.php` (GA4, SEO, JSON-LD, Images & Performance) | 54 | 0 | 0 |
| **Total** | **271** | **0** | **0** |

Primary local `trailcart` database was verified untouched (`U:16`, `U:61`, `P:1`, `P:2`, `P:3`, `P:26` unchanged).

## 5. Minimal Test-Harness Portability Fixes (No App Behavior Changed)

1. Replaced hardcoded Windows paths (`d:/GAHANA/...`, `C:\xampp\php\php.exe`, scratch worker paths) with `dirname(__DIR__, 2)`, `PHP_BINARY`, and `__DIR__ . '/workers/*.php'`.
2. Replaced Windows-only `'NUL'` stream redirections with `PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'`.
3. Replaced hardcoded `TABLE_SCHEMA = 'trailcart'` in test metadata checks with `TABLE_SCHEMA = DATABASE()`.
4. Stripped `USE trailcart;` inside test scripts (`test_step2/5/6/7.php`) and `setup_test_db.php` when re-executing migrations against `trailcart_test` (production migration SQL files left untouched).
5. Added `tests/integration/hydrate_env.php`, `env_prepend.php`, and `ci_router.php` so OS environment variables override any local `.env` even when PHP's `variables_order=GPCS` and `php -S` ignores `-d auto_prepend_file` on router scripts.
6. Updated the single superseded Step 3 placeholder check (`"Add to Cart — Coming in Step 4"`) to verify the live Step 4 `Add to Cart` button (`data-add-to-cart`, `id="add-to-cart-button"`).
7. Split Step 2's direct-view check to verify both router blocking (`404`, no leaked HTML) and direct view-file `TRAILCART_VIEW` guard exit cleanly.

## 6. Known Limitations

1. GitHub Actions has **not** yet executed remotely on GitHub — the workflow was validated locally mirroring the exact CI steps; push the branch to trigger the first real `ubuntu-latest` run.
2. Live Razorpay TEST mode API calls and live GA4 DebugView ingestion remain unverified (credentials intentionally empty in CI).
3. No deployment / CD workflow is included (deferred to a separate hosting-specific step).
4. `test_step5.php` prints benign CLI `session_start()` warnings when exercising `Session` after stdout output in CLI mode (HTTP requests produce zero warnings).
