# TrailCart — Step 5 Validation Report

**Date:** 2026-12-31  
**PHP Version:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  
**MySQL Version:** MySQL Server 8.0.35 (`MySQL80` service running)  
**Composer Autoload:** `dump-autoload --optimize` generated **90 classes**  
**PHP Lint (`php -l`):** **50 / 50** project PHP files passed (0 errors)  
**Step 5 Mocked & HTTP Suite:** **39 passed, 0 failed**

> **Honest Real-API Status:** Real Razorpay TEST mode API requests were **NOT** executed because `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, and `RAZORPAY_WEBHOOK_SECRET` are currently empty in the local `.env`. All Razorpay API interactions below were validated against a `MockRazorpayGateway` implementing `PaymentGatewayInterface`, plus real credential-guard tests on `RazorpayGateway`.

## Summary

| Suite | Result |
| --- | --- |
| PHP syntax (`php -l`, 50 files) | **PASS (50/50)** |
| Composer autoload optimization | **PASS (90 classes)** |
| Step 5 suite (`test_step5.php`, mocked Razorpay + live HTTP/MySQL) | **PASS (39/39)** |
| Step 4 regression (`test_step4.php`) | **PASS (38/38)** |
| Step 2 regression (`test_step2.php`) | **44 passed, 1 expected diff** (`users=1, login_attempts=2` — existing local user preserved) |
| Step 3 regression (`test_step3.php`) | **37 passed, 2 expected diffs** (Step 4 replaced disabled placeholder button; `users=1` existing local user preserved) |

## SDK Installation Finding
Installing `razorpay/razorpay` (2.9.4) via Composer failed on Windows because PHP's `zip` extension is not enabled in XAMPP and `w64devkit/unzip.EXE` cannot extract the archive's symlink (`CLAUDE.md -> AGENTS.md`). `composer.json` and `composer.lock` were restored cleanly (`rmccue/requests` removed), and TrailCart implements `RazorpayGateway` directly against the official Razorpay REST API v1 (`https://api.razorpay.com/v1/`) using PHP `curl` (strict TLS, timeouts, HTTP Basic Auth) and native `hash_hmac('sha256', ...)` + `hash_equals()`.

## Step 5 Checklist Results

| # | Test | Status | Evidence |
| --- | --- | --- | --- |
| 1 | Migration `003_add_checkout_snapshot_columns.sql` | **PASS** | Added 6 shipping snapshot columns to `orders` and `variant_name` to `order_items` |
| 2 | Real gateway missing-credentials guard | **PASS** | `RazorpayGateway::createOrder()` fails cleanly when `.env` keys are empty |
| 3 | Real gateway live-key rejection | **PASS** | `rzp_live_*` key strictly rejected (`isConfigured() === false`, `getPublicKeyId() === ''`) |
| 4 | Authenticated checkout access | **PASS** | Authenticated `GET /checkout` → `200` |
| 5 | Guest checkout redirect & intended URL | **PASS** | Guest `GET /checkout` → `302 /login`; login redirects back to `/checkout` |
| 6 | Empty cart rejection | **PASS** | `OrderService::createPendingOrderFromCart()` → `422` |
| 7 | Invalid delivery details | **PASS** | All 6 invalid fields returned `422` with per-field errors |
| 8 | Server-side order total & price tampering ignored | **PASS** | Client `total_amount=1.00`, `unit_price=0.01` ignored; saved `6998.00` |
| 9 | Order & item snapshots | **PASS** | `product_name`, `variant_name`, `sku`, `unit_price`, `quantity`, `line_total`, and shipping fields stored |
| 10 | Stock not reserved or decremented | **PASS** | `product_variants.stock_quantity` unchanged after order creation |
| 11 | Razorpay order creation (paise) | **PASS** | Created mock order with `amount=699800`, `currency=INR` |
| 12 | Razorpay API failure handling | **PASS** | Mock API error returned `502` cleanly |
| 13 | Pending Razorpay order reuse | **PASS** | Second call returned same `razorpay_order_id` without duplicate API call |
| 14 | Order remains pending before verification | **PASS** | `payment_status === 'pending'` after Razorpay order creation |
| 15 | Cart behavior before & after payment | **PASS** | Intact (`2`) before verification; cleared (`0`) after verified `captured` payment |
| 16 | Valid payment signature | **PASS** | HMAC-SHA256 verified + fetched `captured` → `paid` / `confirmed` |
| 17 | Invalid payment signature | **PASS** | Rejected (`400`) without marking order paid |
| 18 | Wrong Razorpay order ID | **PASS** | Rejected (`400`) |
| 19 | Payment ID reuse protection | **PASS** | Reusing `pay_MOCK001` on a second order rejected (`409`) |
| 20 | Duplicate payment callback | **PASS** | Returned `200` idempotently (`already_paid: true`) |
| 21 | Payment failure handling | **PASS** | Recorded as `failed` without marking order paid |
| 22 | Invalid webhook signature | **PASS** | Bypassed CSRF; rejected (`401`) on both service and live HTTP `POST /api/webhooks/razorpay` |
| 23 | Valid & duplicate webhook delivery | **PASS** | First delivery marked order `paid`; duplicate delivery acknowledged (`duplicate: true`) |
| 24 | Late `payment.failed` webhook guard | **PASS** | Did not downgrade already-`paid` order |
| 25 | Unauthorized order access | **PASS** | Non-owner `GET /orders/{ref}` → `403`; owner → `200` |
| 26 | Checkout CSRF rejection | **PASS** | `POST /api/checkout/orders` with invalid CSRF → `419` |
| 27 | `checkout.js` asset serving | **PASS** | `GET /assets/js/checkout.js` → `200` (`application/javascript`) |
| 28 | Cleanup verification | **PASS** | `users=1` (pre-existing local user untouched), `orders=0`, `payments=0`, `webhook_events=0` |

## Real Razorpay TEST Mode Manual Verification Procedure

Once you add your Razorpay TEST credentials to `trailcart/.env`:

1. Set in `D:\GAHANA\Projects\E-commerce_website_Gaamie\trailcart\.env`:
   ```env
   RAZORPAY_KEY_ID=rzp_test_YOUR_KEY_ID
   RAZORPAY_KEY_SECRET=YOUR_TEST_KEY_SECRET
   RAZORPAY_WEBHOOK_SECRET=YOUR_WEBHOOK_SECRET
   ```
2. Start the local server:
   ```powershell
   cd d:\GAHANA\Projects\E-commerce_website_Gaamie\trailcart
   C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
   ```
3. Expose localhost over HTTPS (e.g., `ngrok http 8000`) and configure a TEST-mode webhook in the Razorpay Dashboard pointing to `https://<your-tunnel>/api/webhooks/razorpay` for events `payment.authorized`, `payment.captured`, `payment.failed`, and `order.paid`.
4. Sign in at `http://localhost:8000/login`, add an item to your cart, visit `/checkout`, fill delivery details, and click **Pay Now**.
5. Complete a **TEST mode** payment using Razorpay's official test card/UPI details.
6. Confirm:
   - You are redirected to `/orders/TC-...` showing **Payment Verified & Order Confirmed** (`payment_status=paid`, `order_status=confirmed`).
   - `payments` row has `signature_verified = 1` and real `order_...` / `pay_...` test IDs.
   - `webhook_events` records the signed webhook delivery with `processing_status = 'processed'`.
   - Cart is empty after confirmed payment.
   - Test a failed/cancelled payment to confirm the order stays `pending`/`failed` and the cart stays intact.

## Known Limitations
- **Live TEST-mode API not yet run:** Requires your `rzp_test_*` keys in `trailcart/.env`.
- **No stock reservation or decrement:** Intentionally deferred to Step 6.
- **No refunds, admin order dashboard, or live mode.**
- **`.env` placement:** Existing local `.env` still resides at `D:\GAHANA\Projects\E-commerce_website_Gaamie\.env`; move/copy it into `trailcart/.env` when running `php -S` directly.
- **CLI test warning note:** During `test_step5.php`'s in-process service section, PHP emitted benign `session_start(): Session cannot be started after headers have already been sent` warnings because the CLI test script printed stdout before invoking `Session::start()`; HTTP requests emitted no warnings.
- **Headless browser Checkout modal:** `checkout.js` serving and API contracts were verified via HTTP; opening Razorpay's external Checkout modal requires a real browser and `rzp_test_` credentials.
