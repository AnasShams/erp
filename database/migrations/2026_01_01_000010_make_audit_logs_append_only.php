<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The audit trail can be added to, never edited or deleted, even by the application's own database role.
 * shortcut: a row trigger does not stop TRUNCATE or someone who owns the table dropping the trigger;
 * move the log to a role-separated schema or an external store before external auditors rely on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared("CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS \$\$
            BEGIN RAISE EXCEPTION 'audit_logs is append-only'; END; \$\$ LANGUAGE plpgsql");
        DB::unprepared('CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs
            FOR EACH ROW EXECUTE FUNCTION audit_logs_append_only()');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_logs_append_only()');
    }
};
