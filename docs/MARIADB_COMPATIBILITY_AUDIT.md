# TrailCart — MariaDB 11.8.10 Compatibility Audit

**Audit Date:** 2026-12-31  
**Target Server Reported by InfinityFree:** **MariaDB 11.8.10** (not MySQL 8)  
**Scope:** Read-only inspection of `database/migrations/001`–`006`, `database/seeds/001_seed_initial_data.sql`, `app/Core/MigrationRunner.php`, `app/Core/Database.php`, and all SQL queries across `app/Repositories/`, `app/Services/`, and `app/Models/User.php`.  
**Changes Made:** **None** — no genuine incompatibility was found requiring code or migration edits.

---

## Executive Verdict

**PASS (Static Audit) — TrailCart is compatible with MariaDB 11.8.10 without code or migration changes.**

*(Live execution notice: No MariaDB 11.8 instance was available locally during this audit — Docker Desktop's daemon is stopped, and XAMPP bundles **MariaDB 10.4.32**, which predates `FOR UPDATE SKIP LOCKED` introduced in MariaDB 10.6.0. Accordingly, compatibility below is verified by line-by-line static SQL audit against documented MariaDB 11.8 syntax/semantics, **not** by live execution on 11.8.10. Live verification happens when importing into phpMyAdmin.)*

---

## 1. Local Environment Availability Check

| Tool | Status | Notes |
| --- | --- | --- |
| `mariadb` / `mariadbd` in `PATH` | Not installed | — |
| Docker Desktop | Installed, **daemon not running** | Cannot pull/run `mariadb:11.8` container automatically |
| XAMPP `C:\xampp\mysql\bin\mysqld.exe` | **MariaDB 10.4.32** (not running) | Too old for `FOR UPDATE SKIP LOCKED` (added in 10.6.0); not started to avoid conflicting with MySQL 8.0.35 on port `3306` |
| Active local DB server | MySQL 8.0.35 | Previously validated all 6 migrations, seed, and **337/337** assertions |

---

## 2. Compatibility Check Matrix (MariaDB 11.8.10)

| # | Area | Status | Findings & Evidence |
| --- | --- | :---: | --- |
| 1 | **`CREATE TABLE` & DDL syntax** (`001`–`006`, `MigrationRunner.php`) | **PASS** | Uses standard `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`. Does **not** use MySQL 8-only `utf8mb4_0900_ai_ci` collation, invisible indexes, descending key specs, functional indexes, or `CREATE DATABASE` / `USE` statements. |
| 2 | **`JSON` columns & functions** (`product_variants.attributes`, `webhook_events.payload`, seed `JSON_OBJECT()`) | **PASS** *(minor internal diff)* | On MariaDB 10.2.7+ (incl. 11.8.10), `JSON` is an alias for `LONGTEXT` with an automatic `CHECK (json_valid(col))` constraint. `JSON_OBJECT(...)` in `001_seed_initial_data.sql` is natively supported. TrailCart uses PHP `json_decode()`/`json_encode()` and **never** uses MySQL-only `->`, `->>`, `JSON_TABLE`, or `LATERAL`. Expect `SHOW CREATE TABLE` to show `longtext` + `json_valid(...)`. |
| 3 | **`CHECK` constraints** (`001_create_initial_schema.sql`) | **PASS** | MariaDB has enforced `CHECK` constraints natively since **10.2.1** (incl. 11.8.10). All constraint names are globally unique and use standard predicates (`base_price >= 0.00`, `price >= 0.00`, `stock_quantity >= 0`, `reserved_quantity >= 0`, `reserved_quantity <= stock_quantity`, `quantity > 0`, `subtotal >= 0.00 AND total_amount >= 0.00`, `unit_price >= 0.00 AND quantity > 0 AND line_total >= 0.00`, `amount >= 0.00`). |
| 4 | **Foreign keys & indexes** (`001`–`005`) | **PASS** | Standard named `FOREIGN KEY` constraints (`RESTRICT`, `CASCADE`, `SET NULL`, `ON UPDATE CASCADE`). Largest indexed `VARCHAR` is `255` chars (`1020` bytes under `utf8mb4`), well below InnoDB's `3072`-byte key prefix limit. All `GROUP BY` queries (`ProductRepository.php`) explicitly list all non-aggregated columns (safe under `ONLY_FULL_GROUP_BY`). |
| 5 | **`DECIMAL(10,2)` behaviour** | **PASS** | Exact fixed-point arithmetic behaves identically on MariaDB 11.8 and MySQL 8. PHP cart/order/payment calculations use exact integer paise (`CartService::decimalToPaise()`). |
| 6 | **Transactions & error codes** | **PASS** | Standard InnoDB ACID transactions (`beginTransaction` / `commit` / `rollBack`). Error codes handled by TrailCart — `1213` (deadlock), `1205` (lock wait timeout), and `1062` (duplicate key) — are identical in MariaDB 11.8. |
| 7 | **`SELECT ... FOR UPDATE SKIP LOCKED`** (`StockReservationRepository.php:242`) | **PASS** *(on 10.6+ / 11.8)* | Supported natively in MariaDB **10.6.0+** (including **11.8.10**). Note: would fail only on MariaDB `< 10.6` (such as XAMPP's 10.4.32). On InfinityFree free hosting, `scripts/expire_reservations.php` (the sole caller) cannot run anyway due to no SSH/cron. |
| 8 | **`INSERT` / `UPDATE` syntax** | **PASS** | `001_seed_initial_data.sql` uses `ON DUPLICATE KEY UPDATE col = VALUES(col)` — **NOT** MySQL 8.0.20's `AS new` alias syntax (which MariaDB rejects!). `CartRepository.php` uses `ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)` (fully supported in MariaDB 11.8). All `UPDATE ... WHERE ... LIMIT 1` queries are valid in MariaDB 11.8. No `RETURNING` clause mismatches. |
| 9 | **Unique constraints & `NULL` handling** | **PASS** | InnoDB allows multiple `NULL` values inside `UNIQUE KEY` indexes identically in MySQL 8 and MariaDB 11.8 (required by `payments(gateway, gateway_payment_id)` where unpaid attempts hold `NULL`). |
| 10 | **SQL functions, dates & PDO options** | **PASS** | Functions used: `COUNT(*)`, `COALESCE`, `SUM`, `MIN`, `CASE WHEN`, `NOW()`, `DATE_ADD(NOW(), INTERVAL N MINUTE)`, `DATE_SUB(NOW(), INTERVAL 15 MINUTE)`, `CURRENT_TIMESTAMP`, `ON UPDATE CURRENT_TIMESTAMP`, `DATABASE()`, `JSON_OBJECT()`, `LAST_INSERT_ID()`, `LIMIT :limit OFFSET :offset`. `Database.php` uses `PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci'` with `PDO::ATTR_EMULATE_PREPARES => false`; all named placeholders in every query are unique (no reused named parameter). |

---

## 3. MySQL-Specific Constructs Checked & Confirmed Absent

Confirmed **0 occurrences** across `app/`, `database/`, and `config/`:
- `utf8mb4_0900_ai_ci` / `utf8mb4_0900_as_cs`
- `INSERT ... VALUES (...) AS new ... ON DUPLICATE KEY UPDATE`
- `JSON_TABLE()`, `->`, `->>` JSON path operators
- `LATERAL` derived tables
- `REGEXP_LIKE()`
- `ANY_VALUE()`
- Invisible / functional / expression indexes
- Hardcoded `CREATE DATABASE trailcart` or `USE trailcart`

---

## 4. Minor MariaDB Nuances to Know (Non-Breaking)

1. **`JSON` column display:** `SHOW CREATE TABLE product_variants` on MariaDB 11.8 will display `` `attributes` longtext ... CHECK (json_valid(`attributes`)) `` instead of `json`. This is expected MariaDB behaviour; valid JSON is still enforced and PHP receives JSON strings identically.
2. **Unsigned subtraction (`stock_quantity - reserved_quantity`):** Safe because `chk_product_variants_reserved_lte_stock` guarantees `reserved_quantity <= stock_quantity` before any subtraction occurs.
3. **Collation check:** `utf8mb4_unicode_ci` is natively available on MariaDB 11.8.10 (unlike MySQL 8's `utf8mb4_0900_ai_ci`, which would have failed).
4. **Connection error reporting:** `Database.php` uses `mysql:` DSN prefix, which is correct for **both** MySQL and MariaDB under PHP's `pdo_mysql` driver.

---

## 5. Required Changes

**None required for MariaDB 11.8.10.** All 6 migrations (`001`–`006`), `001_seed_initial_data.sql`, `MigrationRunner.php`, `Database.php`, repositories, and services are statically compatible as-is.

---

## 6. Recommended Live Verification After Importing into InfinityFree phpMyAdmin

Because live MariaDB 11.8.10 execution was not possible locally, verify these 4 checks in phpMyAdmin immediately after importing `001`–`006` and `001_seed_initial_data.sql` into `if0_43812333_trailcart`:

1. Confirm server version:
   ```sql
   SELECT VERSION();
   ```
2. Confirm all 14 tables (13 app tables + `schema_migrations`) exist:
   ```sql
   SELECT COUNT(*) AS table_count FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE();
   ```
   *(Expected: `14`)*
3. Confirm seed rows and JSON `attributes` parsed cleanly:
   ```sql
   SELECT sku, price, stock_quantity, attributes FROM product_variants ORDER BY id ASC;
   ```
   *(Expected: 6 rows with valid JSON strings)*
4. Confirm `CHECK` constraint enforces `reserved_quantity <= stock_quantity`:
   ```sql
   -- Expect this to FAIL with a CHECK constraint violation (no row modified):
   UPDATE product_variants SET reserved_quantity = stock_quantity + 1 WHERE sku = 'TC-BP-40L-OLV';
   ```
   *(Expected: error `CONSTRAINT chk_product_variants_reserved_lte_stock failed` / SQLSTATE `23000`)*

---

## 7. Final Conclusion

**Yes — TrailCart can safely use MariaDB 11.8.10** (based on complete static SQL and PDO compatibility audit; no code or migration modifications needed). Complete the 4 quick phpMyAdmin checks above right after import to confirm live behaviour on InfinityFree's exact build.
