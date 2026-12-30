# TrailCart — Payment Integration & Testing Guide (Razorpay)

**Date:** 2026-12-31  
**Mode Supported Currently:** **TEST MODE ONLY** (`rzp_test_*`). Live Razorpay keys (`rzp_live_*`) are intentionally rejected by `app/Services/RazorpayGateway.php`.  
**No PAN, bank account, or live merchant KYC onboarding is required for Razorpay TEST mode or mocked testing.**

---

## 1. Current Architecture

TrailCart integrates with Razorpay using a clean interface and zero-dependency REST API v1 client:

- `config/razorpay.php` — reads `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` from environment.
- `app/Services/PaymentGatewayInterface.php` — decouples `PaymentService` from the concrete HTTP client so automated tests can inject `MockRazorpayGateway` / `MockStep6Gateway`.
- `app/Services/RazorpayGateway.php` — calls `https://api.razorpay.com/v1/orders` (`POST`) and `/v1/payments/{id}` (`GET`) via PHP `curl` with `CURLOPT_SSL_VERIFYPEER=true`, `CURLOPT_SSL_VERIFYHOST=2`, 10s connect / 15s total timeouts, and HMAC-SHA256 verification using `hash_equals()`.
- `app/Services/PaymentService.php` — orchestrates order reuse, callback verification, failure recording, and idempotent webhook processing, calling `InventoryReservationService::confirmForPaidOrder()` inside a DB transaction.
- `app/Controllers/PaymentController.php` — exposes authenticated + CSRF-protected payment endpoints and the signature-authenticated webhook endpoint (`POST /api/webhooks/razorpay`).

**Secret Safety:**
- Only the public `RAZORPAY_KEY_ID` (`rzp_test_...`) is ever sent to browser JavaScript.
- `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` remain strictly server-side and are never logged or returned in JSON responses.

---

## 2. Verification Matrix (Mocked vs Real Gateway)

| Area | Implemented | Verified (Mocked / Automated) | Verified (Real Razorpay TEST API) |
| --- | :---: | :---: | :---: |
| Checkout order creation + 15-min stock reservation | Yes | Yes (`test_step5.php`, `test_step6.php`) | No |
| Authoritative INR → paise total calculation (ignores client prices) | Yes | Yes (`test_step5.php`) | No |
| `POST /v1/orders` creation & reusable pending order lookup | Yes | Yes (mocked HTTP response) | **Not verified** |
| Razorpay Checkout JS modal rendering & callback flow | Yes | JS syntax checked only | **Not verified** |
| Callback HMAC-SHA256 signature verification (`hash_equals`) | Yes | Yes (valid, invalid, tampered) | **Not verified** |
| `GET /v1/payments/{id}` server-side amount/currency/status match | Yes | Yes (mocked response) | **Not verified** |
| Payment ID reuse protection (`UNIQUE(gateway, gateway_payment_id)`) | Yes | Yes (`test_step5.php`) | No |
| Duplicate callback idempotency | Yes | Yes (`test_step5.php`) | No |
| Webhook raw-body HMAC-SHA256 auth (no CSRF) | Yes | Yes (valid & invalid signature) | **Not verified** |
| Webhook duplicate event idempotency (`webhook_events` UNIQUE) | Yes | Yes (`test_step5.php`, `test_step6.php`) | **Not verified** |
| Payment failure & pending order retry flow | Yes | Yes (mocked) | **Not verified** |
| Reservation confirmation & late-payment `manual_resolution` policy | Yes | Yes (real MySQL transactions & concurrent workers) | **Not verified** |

---

## 3. Running Current Mocked Automated Tests

The automated suites require **no** Razorpay account or API keys and run safely against an isolated `trailcart_test` database:

```bash
DB_DATABASE=trailcart_test php tests/integration/setup_test_db.php
DB_DATABASE=trailcart_test php tests/integration/test_step5.php
DB_DATABASE=trailcart_test php tests/integration/test_step6.php
```

What is exercised:
- `test_step5.php` (**39/39 passed in Step 9A**): guest redirect, empty cart rejection, invalid delivery fields, server-side total calculation, manipulated client price ignored, Razorpay API failure (`502`), order reuse, valid/invalid HMAC signatures, wrong order ID, payment ID reuse protection, duplicate callback, valid/invalid webhook signature, duplicate webhook event, payment failure, unauthorized order access (`403`), CSRF enforcement (`419`).
- `test_step6.php` (**18/18 passed in Step 9A**): real concurrent MySQL row locking (1 item / 2 buyers, 5 items / 3+2 buyers), reservation expiry, duplicate expiry idempotency, payment before expiry, late payment with stock available (reacquire & confirm) and stock unavailable (`manual_resolution`), duplicate webhook confirmation idempotency, CLI-only guard (`403`).

---

## 4. How to Configure Razorpay TEST Mode Later

1. **Create / sign in to a Razorpay Dashboard account** and switch the toggle to **Test Mode** (no live KYC/bank details required to generate TEST keys).
2. Go to **Account & Settings → API Keys** and click **Generate Test Key**. Copy:
   - `Key ID` (must start with `rzp_test_`)
   - `Key Secret`
3. Add them to your **local or staging `.env` file** (never commit `.env`):
   ```env
   RAZORPAY_KEY_ID=rzp_test_your_key_id
   RAZORPAY_KEY_SECRET=your_test_key_secret
   RAZORPAY_WEBHOOK_SECRET=your_chosen_webhook_secret
   ```
4. **Expose a public HTTPS URL** for webhook testing (only needed when testing webhooks locally):
   - Use a tunneling tool such as **Cloudflare Tunnel** (`cloudflared tunnel --url http://localhost:8000`) or **ngrok** (`ngrok http 8000`).
5. **Register the TEST webhook** in Razorpay Dashboard → **Account & Settings → Webhooks → Add New Webhook**:
   - **Webhook URL:** `https://<your-https-tunnel-or-staging-domain>/api/webhooks/razorpay`
   - **Secret:** exact same value as `RAZORPAY_WEBHOOK_SECRET`
   - **Active Events:** `payment.authorized`, `payment.captured`, `payment.failed`, `order.paid`
6. Restart the PHP server after updating `.env`.

> **Note:** TrailCart intentionally rejects `rzp_live_` keys. Do not place live credentials in `.env` until a dedicated live-mode readiness review, legal/compliance setup, and real-time monitoring are complete.

---

## 5. Manual TEST Mode Verification Checklist (When Keys Are Configured)

### A. Payment Success Flow
1. Log in as a test customer, add an active product variant to the cart, and navigate to `/checkout`.
2. Verify the Razorpay TEST credentials warning banner is **gone**.
3. Fill valid delivery details and click **Pay Now**.
4. Confirm Razorpay Checkout opens in **TEST MODE** displaying the exact INR amount calculated by MySQL.
5. Complete payment using Razorpay's official **test card/UPI** details from the Razorpay test-cards documentation (never use real cards).
6. Verify redirect to `/orders/{orderNumber}` showing:
   - `payment_status = paid`
   - `order_status = confirmed`
   - `signature_verified = 1`
   - `stock_reservations.status = confirmed`
   - `product_variants.stock_quantity` decremented once and `reserved_quantity` decremented once
   - Customer's DB cart cleared

### B. Payment Failure & Retry Flow
1. Place another test order and choose **Failure** in the Razorpay TEST modal (or close the modal).
2. Confirm the order stays `pending`/`failed` (never `paid`), stock remains reserved until expiry, and retry button on `/orders/{orderNumber}` reuses the pending Razorpay order without creating duplicate orders unnecessarily.
3. Run `php scripts/expire_reservations.php` after expiry (or test in staging with an expired `expires_at`) and confirm reserved stock is released cleanly.

### C. Webhook Verification & Idempotency
1. Confirm Razorpay Dashboard **Webhook Logs** show HTTP `200` for `payment.captured` / `order.paid` / `payment.failed` events.
2. Confirm `webhook_events` stores the event with `processing_status = 'processed'` and `gateway = 'razorpay'`.
3. Use Razorpay Dashboard's **Resend Webhook** button for an already-processed event and verify:
   - Endpoint returns HTTP `200` safely
   - No duplicate rows in `payments`
   - No second decrement in `product_variants.stock_quantity`
4. Verify a `POST /api/webhooks/razorpay` request with a tampered `X-Razorpay-Signature` returns HTTP `401` and does not modify order/payment state.
5. Check `storage/logs/app.log` to confirm no API keys, secrets, or raw card/PII payloads appear in logs.

---

## 6. Known Limitations
- Real Razorpay API order creation, Checkout JS modal interaction, and webhook delivery have **not** been executed in this environment.
- Refunds, disputes, settlements, and partial captures are **out of scope** (not implemented).
- `rzp_live_` mode is intentionally disabled in `RazorpayGateway`.
- No automated retry queue exists for failed outbound API calls during order creation; users safely retry from `/orders/{orderNumber}`.
