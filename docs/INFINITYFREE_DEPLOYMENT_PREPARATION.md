# TrailCart — InfinityFree Deployment Preparation

**Date:** 2026-12-31<br>
**Status:** Preparation complete — **nothing uploaded**, no local `.env` modified, no database modified, no business logic changed.<br>
**Reference:** [`docs/INFINITYFREE_DEPLOYMENT_AUDIT.md`](INFINITYFREE_DEPLOYMENT_AUDIT.md)

---

## 1. Changes Made

1. **PHP 8.4 compatibility fix — `public/index.php:56`**
   - Removed the deprecated `E_STRICT` constant (`error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);` → `error_reporting(E_ALL & ~E_DEPRECATED);`).
   - Existing `APP_DEBUG=true` (`E_ALL`, `display_errors=1`) and `APP_DEBUG=false` (`display_errors=0`) behaviour preserved unchanged.
2. **Deployment-only root `.htaccess` template — `deploy/infinityfree/htdocs.htaccess`**
   - Kept `public/.htaccess` **100% unchanged**.
   - Designed strictly to be uploaded and renamed to `/htdocs/.htaccess` on InfinityFree.
3. **Deployment environment template — `deploy/infinityfree/env.infinityfree.example`**
   - Zero real credentials or host-specific passwords.
   - Named without a leading dot so it stays tracked cleanly alongside `.gitignore` rules (`.env`, `.env.*`, `!.env.example`). Copy to `/htdocs/.env` on the server manually and **never** commit `.env`.
   - **Important variable-name note:** TrailCart's `config/database.php` reads **`DB_DATABASE`** and **`DB_USERNAME`** (not `DB_NAME` / `DB_USER`).

---

## 2. `.htaccess` Rule Review & Apache Module Assumptions

Required Apache modules (documented inside `deploy/infinityfree/htdocs.htaccess`):
- **`mod_rewrite`** — internal rewrites into `public/` and blocking private directories/files.
- **`mod_authz_core`** — Apache 2.4+ `Require all denied` (with Apache 2.2 `Order allow,deny` fallback).
- **Core `Options` permission** — `Options -Indexes -MultiViews` (if InfinityFree returns HTTP `500` due to disallowed `Options`, comment out that line).

### Rule-by-Rule Access Trace

| Request | Matching Rule | Result |
| --- | --- | --- |
| `/.env`, `/.git/config`, `/.htaccess` | `<FilesMatch>` + Rule 1 (`(^|/)\.`) | **403 Forbidden** |
| `/app/Core/Env.php`, `/config/database.php`, `/routes/web.php`, `/vendor/autoload.php`, `/storage/logs/app.log` | Rule 2 (`[F,L,NC]`) | **403 Forbidden** |
| `/public/views/admin/dashboard.php`, `/views/home.php` | Rule 3 (`^(public/)?views(/|$)`) | **403 Forbidden** |
| `/assets/evil.php`, `/public/assets/evil.php` | Rule 3 (`assets/.*\.php$`) | **403 Forbidden** |
| `/random.php` (initial external request) | Rule 4 (`ENV:REDIRECT_STATUS ^$` + `THE_REQUEST`) | **403 Forbidden** |
| `/composer.json`, `/README.md`, `/file.sql` | `<FilesMatch>` | **403 Forbidden** |
| `/assets/css/app.css`, `/assets/js/cart.js`, `/robots.txt` (incl. `?v=...`) | Rule 6 (`%{DOCUMENT_ROOT}/public/$1 -f`) → Rule 5 (`^public/` `[L]`) | **200 OK** (served from `public/`) |
| `/`, `/products`, `/products/trekking-backpack`, `/sitemap.xml`, `/api/cart`, `/admin` | Rule 7 (`public/index.php [QSA,L]`) → Pass 2 skips Rule 4 (`REDIRECT_STATUS` set) → Rule 5 stops loop | **Handled by `public/index.php`** |

> **Important post-upload check:** Apache `mod_rewrite` is **not** executed locally by PHP's built-in server. Immediately after uploading to InfinityFree, manually verify in a browser that `/.env`, `/app/Core/Env.php`, `/config/database.php`, `/vendor/autoload.php`, `/routes/web.php`, and `/storage/logs/app.log` all return **HTTP `403`** (never `200`!).

---

## 3. Composer Production Build Procedure

InfinityFree free hosting provides no SSH or Composer CLI, so build `vendor/` locally before uploading:

```powershell
composer install --no-dev --optimize-autoloader --no-interaction
```

Verified locally:
- `composer validate --strict` → `./composer.json is valid`
- `composer install --no-dev --optimize-autoloader --no-interaction` → `Nothing to install, update or remove`, optimized autoload files generated cleanly (6 production-only packages; `vendor/` remains gitignored).

---

## 4. Exact `htdocs/` Upload Structure

```text
htdocs/
├── .htaccess                        # Renamed from deploy/infinityfree/htdocs.htaccess
├── .env                             # Created on host from env.infinityfree.example (NEVER commit)
├── app/                             # Protected (403 via .htaccess)
├── config/                          # Protected (403 via .htaccess)
├── routes/
│   └── web.php                      # Protected (403 via .htaccess)
├── storage/                         # Protected (403 via .htaccess); ensure writable
│   ├── cache/.gitkeep
│   └── logs/.gitkeep
├── vendor/                          # Protected (403 via .htaccess); built locally with --no-dev
└── public/                          # Logical web entry point (public/.htaccess unchanged)
    ├── .htaccess
    ├── index.php
    ├── robots.txt
    ├── views/                       # Protected (403 via .htaccess + TRAILCART_VIEW guard)
    └── assets/
        ├── css/app.css              # Locally compiled minified Tailwind CSS v3 (~24.8 KB)
        ├── images/
        └── js/
```

**Exclude from upload:**
- Local dev `.env`
- `.git/`, `.github/`
- `node_modules/`, `package.json`, `package-lock.json`, `tailwind.config.js`, `resources/`
- `tests/`, `scripts/`, `database/`, `docs/`, `README.md`, `deploy/`
- `composer.json`, `composer.lock`, `composer.phar`
- Local `storage/logs/app.log`

---

## 5. Validation Results

| Check | Result |
| --- | --- |
| `composer validate --strict` | `./composer.json is valid` (exit `0`) |
| `composer install --no-dev --optimize-autoloader --no-interaction` | Passed; optimized autoloader generated (exit `0`) |
| `php -l public/index.php` | No syntax errors detected |
| `E_STRICT` scan in `public/index.php` | **0 matches** |
| Credential scan on `deploy/infinityfree/env.infinityfree.example` | **0 real credentials** (only comment noting `rzp_live_` is rejected) |
| `test_step9b_hardening.php` | **32 passed, 0 failed** |
| `test_step9d_css_csp.php` | **19 passed, 0 failed** |

*(Static check only for `deploy/infinityfree/htdocs.htaccess` — must be live-tested on InfinityFree Apache immediately after upload.)*

---

## 6. Remaining Security & Hosting Limitations
- **`.htaccess` defense-in-depth caveat:** On InfinityFree, private files (`app/`, `config/`, `vendor/`, `.env`) must sit inside `htdocs/` unless `open_basedir` permits sibling folders. Protection relies strictly on Apache honoring `.htaccess` — verify `403` responses immediately after upload.
- **No SSH / CLI / Cron:** Unpaid checkout reservations do not auto-expire on InfinityFree free tier; admins must cancel them manually from `/admin/orders/{id}`.
- **Anti-bot JS challenge (`__test` cookie):** Blocks external Razorpay webhooks and some search crawlers.
- **Live HTTPS / proxy header check:** Keep `FORCE_HTTPS=false` initially on upload, verify whether InfinityFree sets `HTTPS=on` or `X-Forwarded-Proto: https`, then enable `FORCE_HTTPS=true` safely to prevent redirect loops.
- **PHP 8.4 runtime:** Not yet executed on a live PHP 8.4 interpreter locally (local PHP is `8.2.12`).
- **Live Razorpay payments:** Intentionally disabled (`rzp_live_` rejected); TEST mode also remains unverified on InfinityFree outbound cURL.
