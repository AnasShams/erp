<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Organization;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Numbering;
use App\Services\SalesService;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/** One company must never see, change or point at another company's data. */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Company $ours;
    private Company $theirs;
    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->ours = Company::firstOrFail();

        $org = Organization::create(['name' => 'Other Org']);
        $this->theirs = Company::create(['organization_id' => $org->id, 'name' => 'Other Co']);
        $this->outsider = User::create([
            'organization_id' => $org->id, 'name' => 'Outsider', 'email' => 'x@other.test',
            'password' => 'password', 'role' => 'admin', 'is_active' => true,
        ]);
        $this->outsider->forceFill(['email_verified_at' => now()])->save();
        $this->outsider->companies()->attach($this->theirs->id);
    }

    private function ourOrder(): SalesOrder
    {
        $order = SalesOrder::create([
            'number' => Numbering::next('SO'), 'partner_id' => Partner::first()->id,
            'warehouse_id' => Warehouse::first()->id, 'order_date' => now()->toDateString(),
            'status' => 'draft', 'total' => 899,
        ]);
        $order->lines()->create(['product_id' => Product::first()->id, 'quantity' => 1, 'unit_price' => 899, 'line_total' => 899]);

        return $order;
    }

    public function test_every_business_model_is_scoped_to_the_current_company(): void
    {
        $platform = [User::class, Organization::class, Company::class, \App\Models\Role::class, \App\Models\Membership::class, \App\Models\Invitation::class, \App\Models\PlatformUser::class, \App\Models\PlatformAuditLog::class, \App\Models\Plan::class, \App\Models\Subscription::class, \App\Models\BillingPayment::class, \App\Models\AccessGrant::class, \App\Models\AccessRequest::class, \App\Models\SupportGrant::class];

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (in_array($class, $platform, true)) {
                continue;
            }
            $this->assertContains(BelongsToCompany::class, class_uses_recursive($class), $class);
            Tenant::run($this->theirs, fn () => $this->assertSame(0, $class::count(), $class));
        }
    }

    public function test_querying_without_a_company_fails_instead_of_returning_everything(): void
    {
        Tenant::forget();
        $this->expectException(RuntimeException::class);
        Product::count();
    }

    public function test_numbers_codes_and_account_settings_are_per_company(): void
    {
        $this->assertSame('SO-000001', Numbering::next('SO'));

        Tenant::run($this->theirs, function () {
            $this->assertSame('SO-000001', Numbering::next('SO'));
            Product::create(['sku' => 'LAP-001', 'name' => 'Same SKU, other company']);
            $this->assertSame('1100', Tenant::account('receivable'));
            $this->assertSame('companies/'.$this->theirs->id.'/logo.png', Tenant::path('logo.png'));
        });

        $this->theirs->update(['settings' => ['accounts' => ['receivable' => '1150']]]);
        Tenant::run($this->theirs, fn () => $this->assertSame('1150', Tenant::account('receivable')));
        $this->assertSame('1100', Tenant::account('receivable'));
    }

    public function test_another_company_cannot_open_or_act_on_our_documents(): void
    {
        $order = $this->ourOrder();
        $sales = app(SalesService::class);
        $sales->confirm($order);
        $sales->deliver($order);
        $invoice = $sales->invoice($order);
        $partner = Partner::first();

        $this->actingAs($this->outsider);
        $this->get("/sales/{$order->id}")->assertNotFound();
        $this->get("/invoices/{$invoice->id}")->assertNotFound();
        $this->get("/partners/{$partner->id}/edit")->assertNotFound();
        $this->get('/partners')->assertOk()->assertDontSee($partner->name);
        $this->get('/users')->assertOk()->assertDontSee('admin@erp.test');
        $this->get('/users/'.User::where('email', 'admin@erp.test')->value('id').'/edit')->assertNotFound();
    }

    public function test_forms_reject_ids_that_belong_to_another_company(): void
    {
        $theirSales = User::create([
            'organization_id' => $this->theirs->organization_id, 'name' => 'S', 'email' => 's@other.test',
            'password' => 'password', 'role' => 'sales', 'is_active' => true,
        ]);
        $theirSales->forceFill(['email_verified_at' => now()])->save();
        $theirSales->companies()->attach($this->theirs->id);

        $this->actingAs($theirSales)->post('/sales', [
            'partner_id' => Partner::first()->id,
            'warehouse_id' => Warehouse::first()->id,
            'order_date' => now()->toDateString(),
            'lines' => [['product_id' => Product::first()->id, 'quantity' => 1, 'unit_price' => 1]],
        ])->assertSessionHasErrors(['partner_id', 'warehouse_id', 'lines.0.product_id']);
    }

    public function test_the_database_refuses_a_row_pointing_into_another_company(): void
    {
        $ourAccount = Account::firstOrFail();

        $this->expectException(QueryException::class);
        Tenant::run($this->theirs, function () use ($ourAccount) {
            $entry = \App\Models\JournalEntry::create(['number' => 'JE-X', 'date' => now()->toDateString(), 'memo' => 'x']);
            $entry->lines()->create(['account_id' => $ourAccount->id, 'debit' => 1]);
        });
    }

    public function test_users_can_only_switch_to_companies_they_were_given(): void
    {
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();
        $branch = Company::create(['organization_id' => $admin->organization_id, 'name' => 'Branch Co']);

        $this->actingAs($admin)->post('/company', ['company_id' => $branch->id])->assertForbidden();
        $this->actingAs($admin)->post('/company', ['company_id' => $this->theirs->id])->assertForbidden();

        // Even a wrong row in the pivot cannot cross organisations.
        $admin->companies()->attach($this->theirs->id);
        $this->actingAs($admin)->post('/company', ['company_id' => $this->theirs->id])->assertForbidden();

        $admin->companies()->attach($branch->id);
        $this->actingAs($admin)->post('/company', ['company_id' => $branch->id])->assertRedirect();
        $this->get('/partners')->assertOk()->assertDontSee('Acme Retail Ltd');
    }

    public function test_admin_creates_a_usable_company_and_grants_access(): void
    {
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();
        $sales = User::where('email', 'sales@erp.test')->firstOrFail();

        $this->actingAs($admin)->post('/companies', ['name' => 'Branch Co'])->assertRedirect();
        $branch = Company::where('name', 'Branch Co')->firstOrFail();
        Tenant::run($branch, function () {
            $this->assertSame(12, Account::count());
            $this->assertSame(1, Warehouse::count());
        });

        $this->actingAs($admin)->put("/companies/{$branch->id}/users", ['users' => [$sales->id]])->assertRedirect();
        $this->assertEqualsCanonicalizing([$admin->id, $sales->id], $branch->users()->pluck('users.id')->all());

        // Neither someone else's company nor someone else's user can be touched.
        $this->put("/companies/{$this->theirs->id}/users", ['users' => [$admin->id]])->assertNotFound();
        $this->put("/companies/{$branch->id}/users", ['users' => [$this->outsider->id]])->assertSessionHasErrors('users.0');
        $this->actingAs($sales)->get('/companies')->assertForbidden();
    }

    public function test_queued_jobs_run_in_the_company_that_dispatched_them(): void
    {
        Tenant::run($this->theirs, function () {
            dispatch(function () {
                Cache::put('seen-company', Tenant::id());
            })->onConnection('database');
        });

        Tenant::forget();
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);

        $this->assertSame($this->theirs->id, Cache::get('seen-company'));
    }

    public function test_postgres_row_level_security_blocks_even_raw_queries(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level security needs PostgreSQL.');
        }
        $role = DB::selectOne('select rolsuper or rolbypassrls as bypasses from pg_roles where rolname = current_user');
        $this->assertFalse($role->bypasses, 'Run these tests as a non-superuser, or RLS is not being tested.');

        // Every table carrying company_id has a policy, apart from the platform pivot.
        $tables = collect(Schema::getTables(schema: 'public'))->pluck('name')
            ->filter(fn ($t) => $t !== 'company_user' && $t !== 'companies' && Schema::hasColumn($t, 'company_id'));
        $protected = collect(DB::select('select tablename from pg_policies'))->pluck('tablename');
        $this->assertSame([], $tables->diff($protected)->values()->all());

        Tenant::run($this->theirs, function () {
            $this->assertSame(0, DB::table('products')->count());
            $this->assertSame(0, DB::table('journal_lines')->update(['debit' => 0]));
        });

        Tenant::forget();
        $this->assertSame(0, DB::table('products')->count());

        Tenant::set($this->theirs);
        $this->expectException(QueryException::class);
        DB::table('partners')->insert(['id' => (string) \Illuminate\Support\Str::ulid(), 'company_id' => $this->ours->id, 'name' => 'planted']);
    }
}
