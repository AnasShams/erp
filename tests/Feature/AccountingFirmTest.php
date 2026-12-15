<?php

namespace Tests\Feature;

use App\Models\AccessGrant;
use App\Models\AccessRequest;
use App\Models\Company;
use App\Models\Organization;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phase 6: an accounting firm works inside independent client organisations, only as far as each client allows. */
class AccountingFirmTest extends TestCase
{
    use RefreshDatabase;

    private Organization $client;
    private Organization $firm;
    private User $clientAdmin;
    private User $firmOwner;
    private Company $clientCompany;
    private Company $secondCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['erp.use_memberships' => true]);

        $this->client = Organization::firstOrFail();
        $this->clientAdmin = User::where('email', 'admin@erp.test')->firstOrFail();
        $this->clientCompany = Company::where('organization_id', $this->client->id)->firstOrFail();
        $this->secondCompany = Company::provision($this->client, 'Client Branch');

        $this->firm = Organization::create(['name' => 'Numbers & Co', 'type' => 'firm']);
        $this->firmOwner = $this->person($this->firm, 'owner', 'partner@firm.test');
    }

    private function person(Organization $org, string $role, string $email): User
    {
        $user = User::factory()->create(['organization_id' => $org->id, 'role' => $role, 'email' => $email, 'is_active' => true]);
        $company = $org->companies()->first() ?? Company::provision($org, $org->name.' books');
        $company->users()->attach($user->id);

        return $user;
    }

    /** The whole handshake: firm asks with the code, client approves with these terms. */
    private function connect(array $terms = []): AccessGrant
    {
        $this->actingAs($this->firmOwner)->post('/clients/request', ['code' => $this->client->connect_code])->assertSessionHasNoErrors();
        $request = AccessRequest::firstOrFail();

        $this->actingAs($this->clientAdmin)->post("/access/requests/{$request->id}/approve", $terms + [
            'templates' => ['accounting'], 'companies' => [$this->clientCompany->id], 'read_only' => '0',
        ])->assertSessionHasNoErrors();

        return AccessGrant::firstOrFail();
    }

    private function enter(AccessGrant $grant): void
    {
        $this->actingAs($this->firmOwner)->post("/clients/{$grant->id}/open")->assertRedirect(route('dashboard'));
    }

    public function test_the_handshake_gives_exactly_what_the_client_chose(): void
    {
        $grant = $this->connect();
        $this->enter($grant);

        $this->get('/accounting/journal')->assertOk()->assertSee('Working inside')->assertSee($this->client->name);
        $this->get('/sales/create')->assertForbidden();      // not part of "Accounting"
        $this->get('/users')->assertForbidden();             // outsiders never manage people
        $this->get('/audit')->assertForbidden();
        $this->get('/access')->assertForbidden();            // nor change their own access
    }

    public function test_the_hard_cap_holds_even_if_a_grant_contains_forbidden_permissions(): void
    {
        $grant = $this->connect();
        $grant->update(['permissions' => array_merge($grant->permissions, ['user.manage', 'audit.view', 'client.access'])]);
        $this->enter($grant);

        $this->get('/users')->assertForbidden();
        $this->get('/audit')->assertForbidden();
        $this->assertNotContains('user.manage', $grant->fresh()->effectivePermissions());
    }

    public function test_look_only_means_no_changes_at_all(): void
    {
        $grant = $this->connect(['read_only' => '1', 'templates' => ['accounting', 'inventory']]);
        $this->enter($grant);

        $this->get('/accounting/journal')->assertOk();
        $this->post('/accounting/journal', ['memo' => 'x'])->assertForbidden();
        $this->post('/products', ['sku' => 'X', 'name' => 'X', 'unit' => 'pc', 'sale_price' => 1, 'reorder_level' => 0])->assertForbidden();
    }

    public function test_only_the_granted_companies_exist_for_the_firm(): void
    {
        $grant = $this->connect();
        $this->enter($grant);

        $this->post('/company', ['company_id' => $this->secondCompany->id])->assertForbidden();
        $this->post('/company', ['company_id' => $this->clientCompany->id])->assertRedirect();
    }

    public function test_revoking_takes_effect_on_the_very_next_click(): void
    {
        $grant = $this->connect();
        $this->enter($grant);
        $this->get('/accounting/journal')->assertOk();

        $this->flushSession(); // the client's administrator is another person in another browser
        $this->actingAs($this->clientAdmin)->post("/access/grants/{$grant->id}/revoke")->assertRedirect();
        $this->app['auth']->forgetGuards();

        $this->flushSession();
        $this->withSession(['grant_id' => $grant->id])->actingAs($this->firmOwner)->get('/accounting/journal')->assertRedirect(route('clients.index'));
        $this->get('/clients')->assertOk()->assertDontSee('Open');          // gone from the portfolio
        $this->post("/clients/{$grant->id}/open")->assertNotFound();        // and cannot be re-opened
    }

    public function test_an_expired_or_suspended_grant_stops_working(): void
    {
        $grant = $this->connect();
        $this->enter($grant);

        $grant->update(['expires_at' => now()->subMinute()]);
        $this->get('/accounting/journal')->assertRedirect(route('clients.index'));

        $grant->update(['expires_at' => null]);
        $this->enter($grant);
        $this->client->forceFill(['status' => 'suspended'])->save();
        $this->get('/accounting/journal')->assertRedirect(route('clients.index'));
    }

    public function test_every_change_is_labelled_with_the_firm_and_visible_to_the_client(): void
    {
        $grant = $this->connect(['templates' => ['inventory']]);
        $this->enter($grant);
        $this->post('/products', ['sku' => 'FIRM-1', 'name' => 'Added by accountant', 'unit' => 'pc', 'sale_price' => 5, 'reorder_level' => 0])->assertSessionHasNoErrors();

        \App\Support\Tenant::run($this->clientCompany, function () use ($grant) {
            $log = \App\Models\AuditLog::where('auditable_type', 'Product')->where('action', 'created')->latest('id')->firstOrFail();
            $this->assertSame($this->firm->id, $log->via_org_id);
            $this->assertSame($grant->id, $log->grant_id);
            $this->assertSame($this->firmOwner->id, $log->user_id);
        });
        $this->assertDatabaseHas('access_log', ['grant_id' => $grant->id, 'user_id' => $this->firmOwner->id, 'action' => 'opened']);
        $this->assertDatabaseHas('access_log', ['grant_id' => $grant->id, 'action' => 'POST /products']);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($this->clientAdmin)->get('/access')->assertOk()->assertSee('POST /products')->assertSee('Numbers &amp; Co', false);
        $this->get('/audit')->assertOk()->assertSee('Numbers &amp; Co', false);
    }

    public function test_codes_cannot_be_probed_and_rotating_kills_the_old_one(): void
    {
        $this->actingAs($this->firmOwner)->post('/clients/request', ['code' => 'WRONGWRONG12'])->assertSessionHasErrors('code');
        $this->post('/clients/request', ['code' => $this->firm->connect_code])->assertSessionHasErrors('code'); // your own: same message

        $old = $this->client->connect_code;
        $this->actingAs($this->clientAdmin)->post('/access/code')->assertRedirect();
        $this->assertNotSame($old, $this->client->fresh()->connect_code);
        $this->actingAs($this->firmOwner)->post('/clients/request', ['code' => $old])->assertSessionHasErrors('code');
    }

    public function test_requests_and_grants_belong_to_their_own_organisation(): void
    {
        $grant = $this->connect();
        $otherFirm = Organization::create(['name' => 'Other Firm', 'type' => 'firm']);
        $outsider = $this->person($otherFirm, 'owner', 'o@otherfirm.test');
        $stranger = $this->person(Organization::create(['name' => 'Stranger']), 'admin', 'admin@stranger.test');

        $this->actingAs($outsider)->post("/clients/{$grant->id}/open")->assertNotFound();    // another firm's client
        $this->actingAs($stranger)->post("/access/grants/{$grant->id}/revoke")->assertNotFound(); // someone else's grant

        $this->actingAs($outsider)->post('/clients/request', ['code' => $this->client->connect_code]);
        $request = AccessRequest::where('firm_org_id', $otherFirm->id)->firstOrFail();
        $this->actingAs($stranger)->post("/access/requests/{$request->id}/approve", ['templates' => ['accounting'], 'companies' => []])->assertNotFound();
    }

    public function test_only_firms_on_a_firm_plan_with_the_right_role_can_use_it(): void
    {
        $this->actingAs($this->clientAdmin)->get('/clients')->assertForbidden(); // a business is not a firm

        $sales = $this->person($this->firm, 'sales', 'junior@firm.test');
        $this->actingAs($sales)->get('/clients')->assertForbidden();             // no right to open clients

        $this->firm->subscription->update(['plan_id' => Plan::where('key', 'starter')->value('id')]); // 0 clients allowed
        $this->actingAs($this->firmOwner)->post('/clients/request', ['code' => $this->client->connect_code])->assertSessionHasErrors('code');
    }

    public function test_the_client_can_narrow_to_a_date_and_it_is_one_live_grant_per_firm(): void
    {
        $first = $this->connect(['expires_at' => now()->addDays(30)->toDateString()]);
        $this->assertNotNull($first->fresh()->expires_at);

        $this->actingAs($this->firmOwner)->post('/clients/request', ['code' => $this->client->connect_code]);
        $again = AccessRequest::where('status', 'pending')->firstOrFail();
        $this->actingAs($this->clientAdmin)->post("/access/requests/{$again->id}/approve", ['templates' => ['reports'], 'companies' => [$this->clientCompany->id], 'read_only' => '1'])->assertSessionHasNoErrors();

        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertSame(1, AccessGrant::whereNull('revoked_at')->count());
    }

    public function test_a_firm_can_limit_a_client_to_named_people_and_it_applies_on_the_next_click(): void
    {
        $grant = $this->connect();
        $colleague = $this->person($this->firm, 'accountant', 'colleague@firm.test');

        $this->flushSession();
        $this->actingAs($colleague)->get('/clients')->assertOk()->assertSee($this->client->name);       // nobody named: everyone with the right

        $this->actingAs($this->firmOwner)->put("/clients/{$grant->id}/staff", ['users' => [$this->firmOwner->id]])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->actingAs($colleague)->get('/clients')->assertOk()->assertDontSee($this->client->name);
        $this->post("/clients/{$grant->id}/open")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($this->firmOwner)->post("/clients/{$grant->id}/open")->assertRedirect(route('dashboard'));
        $grant->update(['assigned_user_ids' => [$colleague->id]]);                                     // owner removed while working
        $this->get('/accounting/journal')->assertRedirect(route('clients.index'));
    }

    public function test_only_the_firms_own_people_can_be_named_and_only_by_those_who_manage_users(): void
    {
        $grant = $this->connect();
        $clientPerson = $this->clientAdmin;
        $this->actingAs($this->firmOwner)->put("/clients/{$grant->id}/staff", ['users' => [$clientPerson->id]])->assertSessionHasErrors('users.0');

        $junior = $this->person($this->firm, 'sales', 'junior2@firm.test');
        $this->app['auth']->forgetGuards();
        $this->actingAs($junior)->put("/clients/{$grant->id}/staff", ['users' => []])->assertForbidden();
    }
}
