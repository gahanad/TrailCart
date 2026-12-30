# TrailCart — Step 4 Validation Report

**Date:** 2026-12-31  
**PHP Version:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  
**MySQL Version:** MySQL Server 8.0.35 (`MySQL80` service running)  
**Composer Autoload:** `dump-autoload --optimize` generated **82 classes**  
**PHP Lint (`php -l`):** **41 / 41** project PHP files passed (0 errors)  
**Step 4 Cart Suite:** **38 passed, 0 failed**

> Every result below reflects commands actually executed. No credentials are printed or recorded. Existing local user accounts and seeded products were preserved untouched.

## Summary

| Test Area | Result |
| --- | --- |
| PHP syntax (`php -l`, 41 files) | **PASS (41/41)** |
| Composer autoload optimization | **PASS (82 classes)** |
| Step 4 cart suite (`test_step4.php`) | **PASS (38/38)** |
| Step 2 regression suite (`test_step2.php`) | **44 passed, 1 expected diff** (`users=1, login_attempts=1` — existing local user account preserved) |
| Step 3 regression suite (`test_step3.php`) | **37 passed, 2 expected diffs** (Step 4 replaced the disabled placeholder button; `users=1` existing local account preserved) |

## Step 4 Checklist Results

| # | Requirement | Status | Evidence |
| --- | --- | --- | --- |
| 1 | Guest can add an item | **PASS** | `POST /api/cart/items` → `200`, stored in `$_SESSION['guest_cart']` |
| 2 | Authenticated user can add an item | **PASS** | `POST /api/cart/items` persisted in MySQL `carts` & `cart_items`; guest cart merged on login (`db_qty=1`) |
| 3 | Correct variant is added | **PASS** | Exact SKU `TC-BP-40L-OLV` verified |
| 4 | Duplicate variant increases quantity | **PASS** | Adding `1` to existing `2` updated qty to `3` (`10497.00`) |
| 5 | Quantity updates correctly | **PASS** | `PATCH /api/cart/items/{id}` updated `3 → 2`, recalculated total to `8897.00` |
| 6 | Item removal works | **PASS** | `DELETE /api/cart/items/{id}` removed only the requested variant |
| 7 | Cart clear works | **PASS** | `DELETE /api/cart` cleared both guest session cart and authenticated DB `cart_items` |
| 8 | Server calculates correct prices | **PASS** | Exact integer-paise math: `2 × 3499.00 + 1 × 1899.00 = 8897.00` |
| 9 | Manipulated client price ignored | **PASS** | Sent `price=1.00`, `unit_price=0.01`, `total=2.00`, `product_name="Hacked Item"` → server returned `Trekking Backpack`, `3499.00`, `6998.00` |
| 10 | Insufficient stock rejected | **PASS** | Requesting `30` when `25` available returned `409 Conflict` |
| 11 | Inactive product rejected & flagged post-add | **PASS** | Add rejected (`422`); post-add deactivation flagged `stock_issue="inactive_product"` |
| 12 | Inactive variant rejected & flagged post-add | **PASS** | Add rejected (`422`); post-add deactivation flagged `stock_issue="inactive_variant"` |
| 13 | Invalid quantity rejected | **PASS** | `0`, `-2`, `1.5`, `500` all returned `422`; malformed JSON returned `400`; non-numeric `variant_id` returned `422`; unknown `variant_id` returned `404` |
| 14 | Invalid CSRF token rejected | **PASS** | Missing/invalid `X-CSRF-TOKEN` on `POST`, `PATCH`, and `DELETE` returned JSON HTTP `419` |
| 15 | Empty cart renders correctly | **PASS** | `GET /cart` → `200` (`Your cart is empty`); `GET /api/cart` → `item_count: 0` |
| 16 | Cart count updates | **PASS** | SSR nav badge `[data-cart-badge]` rendered `4` after adding 4 units |
| 17 | Post-add stock drop detected | **PASS** | Dropping stock from `5` to `2` with `4` in cart flagged `has_issues: true`, `stock_issue: "insufficient_stock"` |
| 18 | Assets & product detail integration | **PASS** | `GET /assets/js/cart.js` → `200` (`application/javascript`); `/products/trekking-backpack` renders active `data-add-to-cart` button & quantity controls |
| 19 | Auth & catalogue regressions | **PASS** | All functional checks in Steps 2 and 3 passed |

## Database Post-Test State
- `users`: `1` (pre-existing local user account untouched; synthetic test user & cart deleted)
- `products`: `3` (seeded products untouched; temp test products deleted)
- `product_variants`: `6` (seeded variants untouched; temp test variants deleted)

## Known Limitations
- **`.env` placement:** Local `.env` still resides at `D:\GAHANA\Projects\E-commerce_website_Gaamie\.env`. Automated HTTP tests used a temporary scratch `auto_prepend_file` to load it without modifying `public/index.php`. Move/copy `.env` into `trailcart/.env` when running `php -S` directly.
- **No checkout / payment / stock reservation:** Intentionally excluded from Step 4. Because stock is not reserved in the cart, a variant's stock can drop between add-to-cart and reading the cart (handled via warning banners and `stock_issue` flags).
- **Browser JS interaction:** All JSON endpoints, HTML templates, CSRF headers, and JS assets were verified via HTTP requests; interactive click-by-click rendering in a headless browser was not automated.
- **Guest cart merge on login:** Tested via `AuthController::login()` with `1` guest item merged into DB cart; edge cases where two devices edit the same user cart simultaneously are last-write-wins at `cart_items.quantity`.
