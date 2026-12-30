# TrailCart — Frontend Asset Build & CSP Guide

**CSS Tooling:** Tailwind CSS **v3.4.17** (build-time only via npm; zero frontend framework, zero runtime CDN dependency)  
**Source Stylesheet:** `resources/css/app.css`  
**Config File:** `tailwind.config.js`  
**Compiled Production Asset:** `public/assets/css/app.css` (minified, ~24.8 KB)

---

## 1. Prerequisites

- **Node.js:** `>= 18.0.0` (verified locally on **v24.18.0** / npm **11.16.0**)
- Node.js is needed **only when modifying CSS/templates** or rebuilding assets. Hosts without Node.js can deploy the committed `public/assets/css/app.css` directly.

---

## 2. Commands

| Task | Command |
| --- | --- |
| Install build dependencies | `npm install` |
| Development watch build | `npm run dev:css` |
| Production minified build | `npm run build:css` |

Under the hood (`package.json`):
- `dev:css`: `tailwindcss -i ./resources/css/app.css -o ./public/assets/css/app.css --watch`
- `build:css`: `tailwindcss -i ./resources/css/app.css -o ./public/assets/css/app.css --minify`

---

## 3. Source Scanning & Theme Configuration

`tailwind.config.js` scans all locations where TrailCart renders Tailwind utility classes (including server-rendered HTML inside middleware and error fallbacks):
- `./public/views/**/*.php`
- `./public/assets/js/**/*.js`
- `./app/Middleware/**/*.php`
- `./app/Core/**/*.php`

Custom theme extensions preserved verbatim from the previous inline Play CDN config:
- `font-sans`: `Inter, ui-sans-serif, system-ui, sans-serif`
- `font-display`: `Plus Jakarta Sans, Inter, ui-sans-serif, system-ui, sans-serif`

---

## 4. Updated Layouts & Error Pages

All Play CDN `<script src="https://cdn.tailwindcss.com">` tags and inline `tailwind.config` blocks were removed and replaced with `<link rel="stylesheet" href="/assets/css/app.css">`:
- `public/views/layouts/main.php`
- `app/Middleware/AdminMiddleware.php` (403 page)
- `app/Middleware/CsrfMiddleware.php` (419 page)
- `public/views/errors/500.php` (removed inline `<style>` block)
- `app/Core/ErrorHandler.php` (removed inline `style="..."` attributes from fallbacks)

---

## 5. Content Security Policy (CSP) Changes

In `public/index.php`:

| Directive | Before (Step 8 / 9B) | After (Step 9D) |
| --- | --- | --- |
| `script-src` | `'self' https://cdn.tailwindcss.com https://checkout.razorpay.com [GA4] 'unsafe-inline'` | **`'self' https://checkout.razorpay.com [GA4]`** (CDN & `'unsafe-inline'` completely removed) |
| `style-src` (storefront, cart, auth, admin) | `'self' https://fonts.googleapis.com 'unsafe-inline'` | **`'self' https://fonts.googleapis.com`** (`'unsafe-inline'` completely removed) |
| `style-src` (`/checkout` & `/orders/*` only) | `'self' https://fonts.googleapis.com 'unsafe-inline'` | `'self' https://fonts.googleapis.com 'unsafe-inline'` (scoped strictly for Razorpay Checkout modal runtime styles) |

Note: `<script type="application/ld+json">` and `<script type="application/json" data-ga4-event>` are non-executable JSON data blocks and are unaffected by `script-src`.

---

## 6. Deployment Build Requirements

- `node_modules/` is ignored by Git (`.gitignore`).
- **Recommended:** Run `npm run build:css` locally before committing template changes, and deploy the committed `public/assets/css/app.css` alongside PHP code (so production servers do not need Node.js installed).
- Alternatively, if deploying via a container/CI pipeline, run `npm ci && npm run build:css` during the build stage and copy only `public/assets/css/app.css` into the runtime image.

---

## 7. Remaining Limitations
1. Visual pixel-by-pixel rendering was **not** checked in a headless/live browser during this CLI step — perform a quick manual check of `/`, `/products`, `/products/{slug}`, `/cart`, `/login`, `/register`, `/checkout`, and `/admin` after starting the local server.
2. Google Fonts (`fonts.googleapis.com` / `fonts.gstatic.com`) remain loaded externally; self-hosting fonts is optional future polish.
3. `/checkout` and `/orders/*` keep `style-src 'unsafe-inline'` because Razorpay Checkout's runtime modal injects inline `<style>` tags; re-evaluate after live TEST-mode browser verification.
4. `caniuse-lite` printed a non-blocking outdated-database notice during build (safe to refresh later with `npx update-browserslist-db@latest`).
