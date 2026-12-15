# Practice ERP (Laravel 12 + PostgreSQL)

A small but complete ERP built for learning: users and roles, customers and suppliers, products,
a stock ledger, sales orders, purchase orders, invoices and vendor bills, payments, double-entry
accounting, an audit log, and a feature test that walks the whole business loop.

This folder is an **overlay**. It contains only the files that differ from a fresh Laravel install,
so you get a clean framework with this project's code on top.

## Setup

Requirements: PHP 8.2+ (with `pdo_pgsql`), Composer, PostgreSQL.

```bash
# 1. Fresh Laravel app
composer create-project laravel/laravel erp
cd erp

# 2. Copy this overlay over it (merge, overwrite when asked)
cp -r /path/to/laravel-erp-overlay/. .

# 3. Database, owned by a role that is NOT a superuser (superusers skip row-level security)
createuser --pwprompt erp_app
createdb --owner=erp_app erp
```

Edit `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=erp
DB_USERNAME=erp_app
DB_PASSWORD=your-password
```

```bash
# 4. Create tables and demo data, then run
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000 and sign in. Every demo account uses the password `password`:

| Email | Role | Can open |
|---|---|---|
| admin@erp.test | Administrator | everything, plus Users and Audit log |
| sales@erp.test | Sales | partners, products, sales orders, invoices |
| purchasing@erp.test | Purchasing | partners, products, purchase orders, invoices |
| warehouse@erp.test | Warehouse | products, stock, sales and purchase orders |
| accountant@erp.test | Accountant | everything except admin |

The role-to-module map lives in `config/erp.php`.

## Companies and isolation

All customers share one database. An organisation owns companies; every business row carries a `company_id`.

- `App\Support\Tenant` is the only place that knows the current company.
- New business models use `BelongsToCompany`; new tables need a `company_id`, composite foreign keys and a row-level security policy.
- Validate ids with `Tenant::exists()` / `Tenant::unique()`, not the plain `exists:` rule.
- `DB::table()` queries are not scoped by Eloquent: filter by `company_id` yourself.
- Use `Tenant::path()` for per-company cache keys and file paths. Queued jobs keep their company automatically.
- Do not put a transaction-mode pooler (PgBouncer) in front without changing `Tenant::applyToDatabase()`.

## Run the tests

The default Laravel `phpunit.xml` uses in-memory SQLite, which needs `pdo_sqlite`:

```bash
php artisan test
```

SQLite skips the row-level security test. Before a release, also run the suite against PostgreSQL as a non-superuser:

```bash
DB_CONNECTION=pgsql DB_DATABASE=erp_test DB_USERNAME=erp_app php artisan test
```

## Try the whole loop (5 minutes)

1. **Purchase orders** > New: buy 50 Wireless Mouse at 10.00 from Globex. Confirm, **Receive goods**, then **Create vendor bill**.
2. Open the bill and register a payment.
3. **Sales orders** > New: sell 5 Laptops to Acme. Confirm, **Deliver goods**, **Create invoice**, register the payment.
4. Look at **Stock ledger**, **Journal** and **Trial balance** after each step to see what the system wrote.
5. As admin, open **Audit log**.

See `docs/ARCHITECTURE.md` for how it all fits together.

## Operations (production checklist)

- **Mail:** password reset sends email. `MAIL_MAILER=log` (the default) only writes it to `storage/logs`; set a real mailer in `.env` before launch.
- **Database role:** the app must connect as a non-superuser without BYPASSRLS (the migration refuses otherwise in production).
- **Backups:** `bin/backup.sh` dumps the database, checks the dump restores, and keeps the last 14. It needs a separate role that can read every company's rows: `CREATE ROLE erp_backup LOGIN BYPASSRLS CREATEDB PASSWORD '...'; GRANT pg_read_all_data TO erp_backup;` then export `BACKUP_DB_USERNAME` and `BACKUP_DB_PASSWORD`. Run it nightly from cron and copy the files off the machine.
- **CI:** `.github/workflows/ci.yml` runs the whole suite on PostgreSQL as a non-superuser, including the row-level-security tests.
- **Money:** amounts use exact decimal maths (`App\Support\Money`); unit costs keep 4 decimals.
