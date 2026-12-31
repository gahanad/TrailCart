# TrailCart — Database Migrations Guide

**Target Engine:** MySQL 8.0+ (InnoDB, `utf8mb4_unicode_ci`)  
**Migration Runner:** `scripts/migrate.php` (CLI-only; backed by `TrailCart\Core\MigrationRunner`)  
**Tracker Table:** `schema_migrations`

---

## 1. Overview

All migrations (`database/migrations/*.sql`) are **database-name agnostic**. Hardcoded `CREATE DATABASE` and `USE \`trailcart\`;` statements were removed in Step 9C so every migration executes against whichever database is already selected by the environment-configured PDO connection (`DB_DATABASE`).

### Current Migrations (Executed in Ascending Filename Order)
1. `001_create_initial_schema.sql` — core storefront, cart, order, reservation, payment, and webhook tables
2. `002_create_auth_rate_limits.sql` — `login_attempts` rate-limiting table
3. `003_add_checkout_snapshot_columns.sql` — shipping address snapshot columns on `orders` and `variant_name` on `order_items`
4. `004_update_reservations_and_order_statuses.sql` — reservation lifecycle columns/enum, `UNIQUE(order_id, variant_id)`, `manual_resolution` order status
5. `005_create_admin_audit_logs.sql` — `inventory_adjustments` and `order_status_history` audit tables
6. `006_add_ga4_purchase_tracking.sql` — `orders.ga4_purchase_sent_at` for idempotent GA4 `purchase` tracking

Starter seed data (`database/seeds/001_seed_initial_data.sql`) is also database-name agnostic and omits any hardcoded admin account or password.

---

## 2. How to Run Migrations

### Run Pending Migrations
```bash
php scripts/migrate.php
# or explicitly:
php scripts/migrate.php up
```

Windows (XAMPP):
```powershell
C:\xampp\php\php.exe scripts/migrate.php up
```

What the runner does:
1. Confirms `PHP_SAPI === 'cli'` (returns HTTP `403` if ever requested over HTTP).
2. Loads environment configuration via `TrailCart\Core\Env::load()` (`getenv()` → `$_ENV` → `$_SERVER` → default).
3. Validates `DB_DATABASE` is configured and verifies connectivity with `SELECT DATABASE()`.
4. Creates `schema_migrations` if it does not already exist.
5. Runs only pending `*.sql` files in deterministic lexicographical order (`SORT_STRING`).
6. Inserts each filename into `schema_migrations` **only after all statements in that file succeed**.
7. Never drops, creates, or resets an existing database.

### Check Migration Status (Read-Only)
```bash
php scripts/migrate.php status
```

Shows:
- Active database name (never prints passwords or credentials)
- Whether `schema_migrations` exists
- Completed migrations with `executed_at` timestamps
- Pending migrations not yet applied

`status` never mutates the database or creates `schema_migrations`.

---

## 3. How Tracking Works (`schema_migrations`)

```sql
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(255) NOT NULL,
    `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_schema_migrations_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- `UNIQUE KEY uq_schema_migrations_migration (migration)` guarantees a migration filename cannot be recorded twice.
- Re-running `php scripts/migrate.php up` safely skips already-recorded migrations (`Nothing to migrate.`).

### Backfilling an Existing Pre-Step-9C Database
If your local development database already had migrations `001`–`006` applied manually before `schema_migrations` existed, **do not** blindly re-run `up` on `003`/`004`/`006` (MySQL `ALTER TABLE ADD COLUMN` will fail on already-existing columns). Instead, create the tracker table and mark already-applied migrations once after verifying your schema matches:

```sql
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration` VARCHAR(255) NOT NULL,
    `executed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_schema_migrations_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `schema_migrations` (`migration`) VALUES
    ('001_create_initial_schema.sql'),
    ('002_create_auth_rate_limits.sql'),
    ('003_add_checkout_snapshot_columns.sql'),
    ('004_update_reservations_and_order_statuses.sql'),
    ('005_create_admin_audit_logs.sql'),
    ('006_add_ga4_purchase_tracking.sql');
```

Then confirm with `php scripts/migrate.php status`.

---

## 4. Configuring the Database on Managed Hosting

1. Create your empty MySQL 8.0+ database and dedicated user inside your hosting control panel (note the host-assigned prefixed name, e.g. `acct_trailcart_prod`).
2. Ensure the DB user has privileges for `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER`, `INDEX`, and `REFERENCES` on that database (it does **not** need global `CREATE DATABASE` privileges).
3. Configure environment variables via the host's secrets manager or project-root `.env` (outside `public/`):
   ```env
   DB_HOST=<managed-mysql-host>
   DB_PORT=3306
   DB_DATABASE=<host-assigned-db-name>
   DB_USERNAME=<db-user>
   DB_PASSWORD=<strong-password>
   ```
4. Run migrations over SSH:
   ```bash
   php scripts/migrate.php status
   php scripts/migrate.php up
   ```
5. Optionally load initial catalog seed data once (if starting empty):
   ```bash
   mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p "$DB_DATABASE" < database/seeds/001_seed_initial_data.sql
   ```
6. Create the first administrator interactively (CLI-only):
   ```bash
   php scripts/create_admin.php
   ```

---

## 5. Handling Migration Failures

- The runner **stops immediately** on the first failing SQL statement and exits with code `1`.
- The failing migration is **not** inserted into `schema_migrations`, and subsequent migrations are **not** executed.
- Error output redacts configured secret values (`DB_PASSWORD`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`).

### Important MySQL DDL Caveat
MySQL **implicitly commits** most DDL statements (`CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`), so a multi-statement migration that fails on statement #2 cannot automatically roll back statement #1.

Recovery procedure:
1. Back up the database before applying migrations in production.
2. Inspect the exact failing migration reported by `[FAIL]` and check what statement succeeded in that database.
3. Fix the issue (or safely complete/revert the partial DDL manually on that target DB).
4. Re-run `php scripts/migrate.php status` and `php scripts/migrate.php up`.

---

## 6. Remaining Database Portability Limitations
- No automatic **down/rollback** migrations (forward-only SQL migrations).
- No **advisory lock** (`GET_LOCK`) preventing two operators from running `scripts/migrate.php up` at the exact same instant (run migrations from a single release step/operator).
- Pre-existing SQL migrations assume MySQL 8.0+ (`CHECK` enforcement and `FOR UPDATE SKIP LOCKED` require MySQL 8.0.1+); MariaDB or older MySQL 5.7 hosts are not supported.
- Existing local development DBs created before Step 9C need the one-time `schema_migrations` backfill documented above before using `scripts/migrate.php up`.
