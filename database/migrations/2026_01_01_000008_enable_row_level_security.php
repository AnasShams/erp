<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Second safety net under the Eloquent company scope: PostgreSQL only returns or accepts rows of the
 * company named in app.company_id (set by App\Support\Tenant). No company set = no rows.
 * Superusers and BYPASSRLS roles skip these policies, so the app must not connect as one.
 * Every new table with a company_id needs a policy too (TenantIsolationTest fails otherwise).
 */
return new class extends Migration
{
    private const TABLES = [
        'audit_logs', 'sequences', 'partners', 'warehouses', 'products', 'stock_moves',
        'accounts', 'journal_entries', 'journal_lines', 'sales_orders', 'sales_order_lines',
        'purchase_orders', 'purchase_order_lines', 'invoices', 'payments',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $role = DB::selectOne('select rolsuper or rolbypassrls as bypasses from pg_roles where rolname = current_user');
        if ($role->bypasses && app()->isProduction()) {
            throw new RuntimeException('This database role bypasses row-level security. Use a non-superuser role.');
        }

        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY"); // applies to the table owner too
            DB::statement("CREATE POLICY company_isolation ON {$table}
                USING (company_id = current_setting('app.company_id', true))
                WITH CHECK (company_id = current_setting('app.company_id', true))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement("DROP POLICY IF EXISTS company_isolation ON {$table}");
            DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY");
        }
    }
};
