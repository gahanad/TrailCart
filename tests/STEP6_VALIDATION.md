# TrailCart — Step 6 Validation Report

**Date:** 2026-12-31  
**PHP Version:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  
**MySQL Version:** MySQL Server 8.0.35 (`InnoDB`, `MySQL80` running)  
**Composer Autoload:** `dump-autoload --optimize` generated **93 classes**  
**PHP Lint (`php -l`):** **54 / 54** project PHP files passed (0 errors)  
**Step 6 Real Concurrency & Lifecycle Suite:** **18 passed, 0 failed**

> **Honest Payment Status:** Real Razorpay TEST mode API calls have **NOT** been executed because `rzp_test_` credentials are not yet configured in `.env`. Payment confirmation and webhook tests used `MockStep6Gateway` implementing `PaymentGatewayInterface`. All inventory locking, concurrency, expiry, and late-payment checks executed against **real MySQL 8.0.35 InnoDB transactions and multiple concurrent PHP OS processes**.

## Summary

| Suite | Result |
| --- | --- |
| PHP syntax (`php -l`, 54 files) | **PASS (54/54)** |
| Composer autoload optimization | **PASS (93 classes)** |
| Step 6 concurrency & lifecycle (`test_step6.php`) | **PASS (18/18)** |
| Step 5 regression (`test_step5.php`, mocked Razorpay) | **PASS (39/39)** |
| Step 4 regression (`test_step4.php`) | **PASS (38/38)** |
| Step 2 regression (`test_step2.php`) | **44 passed, 1 expected diff** (`users=1, login_attempts=2` — existing local account preserved) |
| Step 3 regression (`test_step3.php`) | **37 passed, 2 expected diffs** (Step 4 replaced disabled placeholder button; `users=1` existing local account preserved) |

## Step 6 Scenario Results

| Scenario | Description | Method | Status | Evidence |
| --- | --- | --- | --- | --- |
| Migration `004` | `stock_reservations` audit columns (`reserved_at`, `released_at`, `confirmed_at`, `status` enum, `UNIQUE(order_id, variant_id)`) + `orders.order_status` `'manual_resolution'` | MySQL DDL | **PASS** | Verified in `information_schema.COLUMNS` |
| **A** | 1 remaining item, 2 concurrent buyers | 2 simultaneous PHP processes (`reserve_worker.php`) | **PASS** | `ok=1, fail409=1`, `stock=1, reserved=1, available=0` |
| **B** | 5 available items, concurrent 3 + 2 | 2 simultaneous PHP processes | **PASS** | `ok=2, stock=5, reserved=5, available=0` |
| **H** | Concurrent multi-variant reservations in opposite order `(A,B)` vs `(B,A)` | 2 simultaneous PHP processes | **PASS** | `ok=2`, `ma_res=3, mb_res=3`, zero deadlocks |
| **C** | Active reservation expires past `expires_at` | `php scripts/expire_reservations.php` | **PASS** | `status=expired`, `released_at` set, `order_status=cancelled`, `reserved_quantity=0` |
| **D** | Duplicate + concurrent expiry workers | 2 simultaneous + 1 sequential `expire_reservations.php` | **PASS** | Stock released exactly once (`reserved=0, stock=2`) |
| **E** | Payment verified before expiry; expiry run afterward | Mocked capture + `expire_reservations.php` | **PASS** | `status=confirmed`, `confirmed_at` set, `stock=1, reserved=0`, expiry ignored it |
| **G** | Duplicate webhook delivery | 2 identical signed webhooks | **PASS** | Confirmation not repeated; `stock=1, reserved=0` |
| **F1** | Late payment after expiry (stock available) | Expiry then late captured webhook | **PASS** | Reacquired stock (`stock=1`), reservation `confirmed`, order `paid` / `confirmed` |
| **F2** | Late payment after expiry (stock unavailable) | Expiry, second buyer reserves last unit, late captured webhook | **PASS** | Payment preserved (`captured`, `signature_verified=1`), order `paid` / `manual_resolution`, `stock=1, reserved=1` (no negative stock or stolen hold) |
| HTTP guard | Direct HTTP access to `scripts/expire_reservations.php` | `php -S` + cURL | **PASS** | Returned HTTP `403` |
| Cleanup | Synthetic test data removed | Post-test SQL counts | **PASS** | `users=1` (pre-existing local user untouched), `orders=0`, `stock_reservations=0` |

## Known Limitations
- **Real Razorpay TEST mode API:** Not executed yet (requires `rzp_test_` keys in `trailcart/.env`).
- **Scheduler setup:** `scripts/expire_reservations.php` must be registered manually in Windows Task Scheduler or cron (e.g., every 1–5 minutes) for automatic background expiry.
- **No automated refunds / admin resolution UI:** Orders flagged `manual_resolution` require manual review/fulfillment/refund (admin order dashboard is intentionally out of scope for Step 6).
- **CLI test warning note:** In-process sections of `test_step6.php` and `test_step5.php` printed benign `session_start()` warnings because CLI stdout preceded `Session::start()`; HTTP and worker processes emitted no warnings.
- **2-worker concurrency scale:** Real multi-process tests validated 2 simultaneous workers per scenario; high-concurrency load testing (e.g., 50–100 workers) was not run in this local environment.
- **`.env` placement:** Existing local `.env` remains at `D:\GAHANA\Projects\E-commerce_website_Gaamie\.env`; copy/move it into `trailcart/.env` when running scripts or `php -S` directly without a fallback.
