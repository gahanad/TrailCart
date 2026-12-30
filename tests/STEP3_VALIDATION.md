# TrailCart — Step 3 Validation Report

**Date:** 2026-12-31  
**PHP Version:** PHP 8.2.12 (`C:\xampp\php\php.exe`)  
**MySQL Version:** MySQL Server 8.0.35 (`MySQL80` service running)  
**Test Suite Result:** **39 passed, 0 failed** (plus **35/35 PHP files** passed `php -l`)

> Every result below reflects commands actually executed. No credentials are printed or recorded.

## Summary

| Area | Checks | Status |
| --- | --- | --- |
| PHP syntax (`php -l`) | All 35 project PHP files (excluding `vendor/`) | **PASS (35/35)** |
| Repository & `EXPLAIN` plans | `getActiveProductsWithVariants()` (2-query eager load, >=2 variants each), `EXPLAIN` for listing, slug, and variant lookups | **PASS (4/4)** |
| Public storefront & assets (guest) | Hero + Shop Now + featured gear, `/products`, `/products/{slug}` for all 3 seeded items, variant pricing & stock, disabled Step 4 placeholder, unknown slug `404`, SVG asset, `products.js` | **PASS (11/11)** |
| Admin authorization guards | Guest `/admin/products` → `302 /login`; customer GET/POST routes → `403` | **PASS (5/5)** |
| Admin CRUD, validation, CSRF & XSS | List (`200`), create form + CSRF, invalid CSRF (`419`), duplicate slug (`422`), negative price (`422`), invalid slug (`422`), `javascript:` image URL (`422`), valid create (`302`), DB persistence, storefront visibility, edit page (`200`), update (`302`), XSS escaped (`&lt;script&gt;`), deactivate CSRF (`419`), deactivate (`302`), DB row preserved (`is_active=0`), inactive slug `404`, hidden from `/products` | **PASS (18/18)** |
| Cleanup verification | Restored to clean seeded state (`products=3`, `variants=6`, `users=0`) | **PASS (1/1)** |

## `EXPLAIN` Query Plans (MySQL 8.0.35)

| Query | Table | `type` | Key Used | `rows` | `Extra` |
| --- | --- | --- | --- | --- | --- |
| Active product listing (`LEFT JOIN` + `GROUP BY`) | `p` | `index` | `PRIMARY` | 3 | `Using where; Backward index scan` |
| Active product listing (`LEFT JOIN` + `GROUP BY`) | `v` | `ref` | `idx_product_variants_product_active` | 1 | — |
| Product lookup by slug | `products` | `const` | `uq_products_slug` | 1 | — |
| Variant lookup by `product_id` | `product_variants` | `ref` | `idx_product_variants_product_active` | 2 | `Using filesort` *(small 2-row result set ordered by `price ASC, id ASC`)* |

## Detailed Storefront Checks
- Guest `GET /` → `200 OK`, displays `"Welcome to TrailCart"`, `"Shop Now"` CTA, `/products` nav link, and all 3 featured products.
- Guest `GET /products` → `200 OK`, lists all 3 active products with aggregated `starting_price` and `total_available_stock` (e.g., Trekking Backpack: `₹3,499.00`, `In Stock (39)`).
- Guest `GET /products/trekking-backpack` → `200 OK`, displays `TC-BP-40L-OLV` (`₹3,499.00`, `25 left`) and `TC-BP-55L-NVY` (`₹4,299.00`, `14 left`), variant `data-*` attributes, and disabled `Add to Cart — Coming in Step 4` button.
- Guest `GET /products/portable-camping-lantern` → `200 OK`, displays `TC-CL-300-WHT` and `TC-CL-600-WRM`.
- Guest `GET /products/insulated-travel-bottle` → `200 OK`, displays `TC-TB-750-BLK` and `TC-TB-1000-STL`.
- Guest `GET /products/does-not-exist` → `404`.
- `GET /assets/images/trekking-backpack.svg` → `200` (`image/svg+xml`).
- `GET /assets/js/products.js` → `200` (contains `data-variant-option`).

## Detailed Admin, Security & Deactivation Checks
- Guest `GET /admin/products` → `302` to `/login`.
- Customer `GET /admin/products`, `GET /admin/products/create`, `POST /admin/products`, `POST /admin/products/1/delete` → all `403`.
- Invalid CSRF on `POST /admin/products` and `POST /admin/products/{id}/delete` → `419`.
- Server-side validation rejected duplicate slug (`trekking-backpack`), negative price (`-50.00`), malformed slug (`Bad Slug!!`), and dangerous image URL (`javascript:alert(1)`) — all returned `422`.
- Valid create (`step3-test-tent`, `7499.50`) persisted in MySQL and rendered immediately at `/products/step3-test-tent`.
- Valid update (`step3-test-tent-updated`, `7999.00`) with `<script>alert("xss")</script>` in description rendered escaped (`&lt;script&gt;`), preventing XSS.
- Deactivation (`POST /admin/products/{id}/delete`) preserved the DB row (`is_active = 0`), returned `404` on `/products/step3-test-tent-updated`, and hid it from `/products`.

## Known Limitations
- **`.env` placement:** Local `.env` still resides at `D:\GAHANA\Projects\E-commerce_website_Gaamie\.env`. Automated HTTP tests used a temporary scratch `auto_prepend_file` to load it without altering `public/index.php`. Move or copy it to `trailcart/.env` to run the web app directly.
- **No variant management UI yet:** Variants are managed via database seed/SQL as scoped for Step 3; admin UI manages product-level fields and activation state.
- **No cart, checkout, search, or filtering yet:** Intentionally deferred; `Add to Cart` is a disabled placeholder for Step 4.
- **JS browser interaction:** `products.js` asset serving, syntax, and HTML `data-*` attributes were verified via HTTP checks; click-driven browser rendering of variant switching was not run in a headless browser.
- **External image URLs:** CSP permits `img-src 'self' data: https:;`; admin `http://` image URLs (non-HTTPS) would be blocked by CSP in modern browsers unless served over HTTPS or locally from `/assets/`.
- **Small-table `EXPLAIN` sort:** `getVariantsByProductId()` shows `Using filesort` on 2 rows when sorting by `price ASC, id ASC`; negligible at normal per-product variant counts.

---

## Static Asset & Product Image Path Fix (2026-12-31)

### Root Causes Identified
1. **Absolute Windows filesystem path in `app/Models/Product.php` (line 57):**  
   The fallback `match ($this->slug)` arm for `insulated-travel-bottle` returned `'D:\GAHANA\Projects\E-commerce_website_Gaamie\trailcart\public\assets\images\insulated-travel-bottle.svg'` instead of `'/assets/images/insulated-travel-bottle.svg'`. Browsers blocked this as `Not allowed to load local resource: file:///D:/GAHANA/...`.
2. **Missing PHP built-in server router passthrough in `public/index.php`:**  
   When started with `php -S localhost:8000 -t public public/index.php`, PHP sends every request—including static JS and SVG files—through `public/index.php`. Without a `PHP_SAPI === 'cli-server'` `return false;` check for existing public assets, `Router::dispatch()` returned `404 Not Found` for `/assets/js/*.js` and `/assets/images/*.svg`.
3. **Seeded `products.image` column values were `NULL`:**  
   The schema column is named `image` (no schema change made). All 3 seeded rows held `NULL`, relying solely on the model fallback.

### Changes Applied
- [Product.php](file:///d:/GAHANA/Projects/E-commerce_website_Gaamie/trailcart/app/Models/Product.php): changed `insulated-travel-bottle` fallback path to `'/assets/images/insulated-travel-bottle.svg'`.
- [index.php](file:///d:/GAHANA/Projects/E-commerce_website_Gaamie/trailcart/public/index.php): added a safe `PHP_SAPI === 'cli-server'` static-file passthrough (`return false;`) using `realpath()` containment inside `public/`, explicitly blocking dot-prefixed paths, `/views/`, and `.php` files. Apache `.htaccess` compatibility is unaffected.
- [001_seed_initial_data.sql](file:///d:/GAHANA/Projects/E-commerce_website_Gaamie/trailcart/database/seeds/001_seed_initial_data.sql) & live `products` table: updated `image` values via safe prepared `UPDATE` statements to:
  - `trekking-backpack` → `/assets/images/trekking-backpack.svg`
  - `portable-camping-lantern` → `/assets/images/portable-camping-lantern.svg`
  - `insulated-travel-bottle` → `/assets/images/insulated-travel-bottle.svg`

### Validation Results
- `php -l` passed on `public/index.php` and `app/Models/Product.php`.
- Asset & route validation against `php -S 127.0.0.1:8096 -t public public/index.php` (**20 passed, 0 failed**):
  - `GET /` → `200` (no `file:///` or `D:\` paths)
  - `GET /products` → `200` (references all 3 `/assets/images/*.svg` paths, no `file:///` or `D:\` paths)
  - `GET /products/insulated-travel-bottle` → `200` (uses `/assets/images/insulated-travel-bottle.svg`, includes `data-variant-option` and `/assets/js/products.js`)
  - `GET /login` → `200` (includes `data-toggle-password` and `/assets/js/auth.js`)
  - `GET /assets/js/auth.js` → `200`, `application/javascript` (1269 bytes)
  - `GET /assets/js/products.js` → `200`, `application/javascript` (3868 bytes)
  - `GET /assets/images/portable-camping-lantern.svg` → `200`, `image/svg+xml` (913 bytes)
  - `GET /assets/images/trekking-backpack.svg` → `200`, `image/svg+xml` (1116 bytes)
  - `GET /assets/images/insulated-travel-bottle.svg` → `200`, `image/svg+xml` (836 bytes)
  - `GET /views/admin/dashboard.php` → blocked (`404`)
  - `GET /.htaccess` → blocked (`404`)
- Step 3 regression suite (`test_step3.php`): **38 passed, 1 expected diff** (`users=1`, preserving the existing local user account; all 38 functional, RBAC, CSRF, XSS, validation, and `EXPLAIN` checks passed).
