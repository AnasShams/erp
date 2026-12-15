<?php

namespace Tests\Feature;

use App\Models\PlatformUser;
use App\Models\Plan;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WipeTenantDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_is_deleted_without_the_database_name_and_everything_tenant_goes_with_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        PlatformUser::create(['name' => 'P', 'email' => 'p@platform.test', 'password' => 'a-long-platform-pass', 'role' => 'owner', 'is_active' => true]);
        $db = DB::connection()->getDatabaseName();

        $this->artisan('erp:wipe-tenant-data')->assertFailed();
        $this->artisan('erp:wipe-tenant-data', ['--confirm-database' => 'something_else'])->assertFailed();
        $this->assertGreaterThan(0, DB::table('organizations')->count());

        $this->artisan('erp:wipe-tenant-data', ['--confirm-database' => $db])->assertSuccessful();

        foreach (['organizations', 'users', 'companies', 'memberships', 'subscriptions', 'invoices', 'journal_entries', 'audit_logs', 'partners'] as $t) {
            $this->assertSame(0, DB::table($t)->count(), $t);
        }
        $this->assertGreaterThan(0, Plan::count());                 // kept
        $this->assertSame(1, PlatformUser::count());                // kept
        $this->assertTrue(Role::whereNull('organization_id')->where('key', 'owner')->exists()); // system roles are back
    }
}
