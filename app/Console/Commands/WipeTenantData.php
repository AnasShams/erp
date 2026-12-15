<?php

namespace App\Console\Commands;

use App\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class WipeTenantData extends Command
{
    protected $signature = 'erp:wipe-tenant-data {--confirm-database= : the exact name of the database you mean to empty}';

    protected $description = 'Delete every organisation, user, company and business record. Keeps plans, platform accounts and the code.';

    /** Everything else is emptied. A table added later is therefore wiped by default, not forgotten. */
    private const KEEP = ['migrations', 'plans', 'plan_entitlements', 'platform_users', 'platform_audit_logs', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    public function handle(): int
    {
        $db = DB::connection()->getDatabaseName();
        $this->line('Target: '.(DB::connection()->getConfig('host') ?: 'local file').' / '.$db);
        $this->line('Organisations: '.DB::table('organizations')->count().', users: '.DB::table('users')->count().', companies: '.DB::table('companies')->count());

        if ($this->option('confirm-database') !== $db) {
            $this->error("Nothing deleted. To go ahead, repeat the command with --confirm-database={$db}");

            return self::FAILURE;
        }

        $tables = collect(Schema::getTables())->pluck('name')->reject(fn ($t) => in_array($t, self::KEEP, true) || str_starts_with($t, 'pg_') || str_starts_with($t, 'sqlite_'))->values();

        if (DB::getDriverName() === 'pgsql') {
            // TRUNCATE skips row-level security and the append-only audit trigger; both are meant for normal use, not for a full reset.
            DB::statement('TRUNCATE '.$tables->map(fn ($t) => '"'.$t.'"')->implode(', ').' RESTART IDENTITY CASCADE');
        } else {
            DB::statement('PRAGMA defer_foreign_keys = ON');   // foreign_keys = OFF is ignored inside a transaction (tests)
            DB::statement('PRAGMA foreign_keys = OFF');
            $tables->each(fn ($t) => DB::table($t)->delete());
            DB::statement('PRAGMA foreign_keys = ON');
        }

        Role::syncSystemRoles();
        $this->info('Emptied '.$tables->count().' tables. Plans and platform accounts were kept; everyone is signed out.');

        return self::SUCCESS;
    }
}
