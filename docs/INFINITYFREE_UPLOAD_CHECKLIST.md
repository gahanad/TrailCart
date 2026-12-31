# TrailCart — InfinityFree Upload Checklist

**Staging Package Path:** `deploy/build/htdocs/`<br>
**Package Size:** **0.99 MB** (`1,035,970` bytes) across **198 files**<br>
**Status:** Built and validated locally — **nothing has been uploaded yet.**

> **Git Warning:** Do **not** commit `deploy/build/` to Git (it contains the generated `vendor/` directory). Upload its contents via FTP/SFTP client (e.g. FileZilla) directly into your InfinityFree `/htdocs/` directory.

---

## 1. Exact Upload Directory

Upload the **contents** of:
```text
deploy/build/htdocs/
```
directly into the remote InfinityFree folder:
```text
/htdocs/
```
*(Ensure hidden dotfiles — specifically `.htaccess` — are visible and uploaded by your FTP client!)*

---

## 2. Files & Directories Included

| Entry | Purpose | Protected by `.htaccess`? |
| --- | --- | :---: |
| `.htaccess` | Copied from `deploy/infinityfree/htdocs.htaccess` (routes requests to `public/`, blocks private dirs & dotfiles) | Yes (hidden file) |
| `app/` | Controllers, Core, Helpers, Middleware, Models, Repositories, Services | **Yes (403)** |
| `config/` | Environment-driven PHP config files (`app.php`, `database.php`, `razorpay.php`, `analytics.php`) | **Yes (403)** |
| `routes/` | Central `web.php` route registry | **Yes (403)** |
| `storage/cache/.gitkeep` | Empty writable cache directory | **Yes (403)** |
| `storage/logs/.gitkeep` | Empty writable logs directory (no local `app.log`) | **Yes (403)** |
| `vendor/` | Production Composer dependencies (`--no-dev --optimize-autoloader`, 6 packages) | **Yes (403)** |
| `public/` | Logical web root: `index.php`, `.htaccess` (unchanged), `robots.txt`, `views/` (protected), `assets/css/app.css`, `assets/js/`, `assets/images/` | Static assets & front controller routed publicly; `views/` blocked (**403**) |

*(Note: `.env` is intentionally **absent** from `deploy/build/htdocs/` so no local credentials can be shipped and future re-uploads cannot overwrite your server `.env`.)*

---

## 3. Files & Directories Excluded

- Local development `.env` (zero credentials shipped)
- `.git/`, `.github/`
- `node_modules/`, `package.json`, `package-lock.json`, `tailwind.config.js`, `resources/` (CSS is already compiled at `public/assets/css/app.css`)
- `tests/` (integration tests & workers)
- `scripts/` (CLI-only scripts; InfinityFree has no SSH/CLI PHP)
- `database/` (import SQL via phpMyAdmin instead)
- `docs/`, `README.md`, `deploy/`
- `composer.json`, `composer.lock`, `composer.phar`
- Local `storage/logs/app.log` and any cache/session/dump files

*(Note: Validation found 5 internal Composer files inside `vendor/symfony/polyfill-*` named `README.md` and `Resources/` — these belong to the third-party runtime packages and are protected by the `vendor/` `.htaccess` deny rule.)*

---

## 4. Configuring `.env` Privately on InfinityFree

1. In the InfinityFree File Manager (or FTP client), create a new file at **`/htdocs/.env`**.
2. Copy the structure from [`deploy/infinityfree/env.infinityfree.example`](../deploy/infinityfree/env.infinityfree.example) and fill in your **real** InfinityFree values privately on the server (never paste the password into Git or docs):
   ```env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://<your-infinityfree-domain>
   FORCE_HTTPS=false
   TRUSTED_PROXIES=

   DB_HOST=sql212.infinityfree.com
   DB_PORT=3306
   DB_DATABASE=if0_43812333_trailcart
   DB_USERNAME=if0_43812333
   DB_PASSWORD=<enter-privately-from-control-panel>

   RAZORPAY_KEY_ID=
   RAZORPAY_KEY_SECRET=
   RAZORPAY_WEBHOOK_SECRET=

   GA4_MEASUREMENT_ID=
   ```
3. After uploading and testing that HTTPS loads cleanly without a redirect loop, you may change `FORCE_HTTPS=true` (only once HTTPS is confirmed working).

---

## 5. Writable Storage Directories

Ensure the PHP web server user can write to:
- `/htdocs/storage/logs/` (typically permissions **`0755`** on InfinityFree; use `0775` only if needed, never `0777` unless required by the host)
- `/htdocs/storage/cache/` (same as above)

Also remember to **import the database schema via phpMyAdmin** before testing dynamic routes (see [`docs/INFINITYFREE_DEPLOYMENT_AUDIT.md`](INFINITYFREE_DEPLOYMENT_AUDIT.md#6-database-import-plan-phpmyadmin)):
1. Import migrations `001` → `006` in order into `if0_43812333_trailcart`.
2. Create and populate `schema_migrations`.
3. Import `database/seeds/001_seed_initial_data.sql`.
4. Insert your first admin account with a locally generated `password_hash()`.

---

## 6. Post-Upload Security Verification URLs

Immediately after uploading, open **every** URL below in a browser and confirm the expected status code:

### Private Paths — MUST Return HTTP `403` (NEVER `200`!)
- `https://<your-domain>/.env` → **`403`**
- `https://<your-domain>/.htaccess` → **`403`**
- `https://<your-domain>/app/Core/Env.php` → **`403`**
- `https://<your-domain>/config/database.php` → **`403`**
- `https://<your-domain>/routes/web.php` → **`403`**
- `https://<your-domain>/vendor/autoload.php` → **`403`**
- `https://<your-domain>/storage/logs/.gitkeep` → **`403`**
- `https://<your-domain>/public/views/home.php` → **`403`**
- `https://<your-domain>/views/home.php` → **`403`**

*(If **any** of the above returns `200` or downloads a file, take the site offline immediately and fix `/htdocs/.htaccess`!)*

### Public Storefront & Assets — MUST Return HTTP `200`
- `https://<your-domain>/` → **`200`** (homepage styled with local CSS)
- `https://<your-domain>/assets/css/app.css` → **`200`** (`text/css`)
- `https://<your-domain>/assets/images/trekking-backpack.svg` → **`200`** (`image/svg+xml`)
- `https://<your-domain>/assets/js/products.js` → **`200`** (JavaScript)
- `https://<your-domain>/products` → **`200`** (lists seeded products)
- `https://<your-domain>/products/trekking-backpack` → **`200`** (variants & Add to Cart work)
- `https://<your-domain>/products/nonexistent-test-slug` → **`404`** (clean styled error page, no stack trace)
- `https://<your-domain>/login` → **`200`**
- `https://<your-domain>/admin` (as guest) → **`302` redirect to `/login`**

### If You Get HTTP `500` Right After Upload
1. Comment out `Options -Indexes -MultiViews` in `/htdocs/.htaccess` (some shared hosts disallow `Options` overrides).
2. Double-check `/htdocs/.env` exists and `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` are correct.
3. Inspect `/htdocs/storage/logs/app.log` via File Manager (never expose it publicly).
