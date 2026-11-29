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

# 3. Database
createdb erp
```

Edit `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=erp
DB_USERNAME=postgres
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

## Run the tests

The default Laravel `phpunit.xml` uses in-memory SQLite, which needs `pdo_sqlite`:

```bash
php artisan test
```

## Try the whole loop (5 minutes)

1. **Purchase orders** > New: buy 50 Wireless Mouse at 10.00 from Globex. Confirm, **Receive goods**, then **Create vendor bill**.
2. Open the bill and register a payment.
3. **Sales orders** > New: sell 5 Laptops to Acme. Confirm, **Deliver goods**, **Create invoice**, register the payment.
4. Look at **Stock ledger**, **Journal** and **Trial balance** after each step to see what the system wrote.
5. As admin, open **Audit log**.

See `docs/ARCHITECTURE.md` for how it all fits together.
