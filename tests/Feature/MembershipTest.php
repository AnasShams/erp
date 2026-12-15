<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 1: one account, several organisations, a role in each. */
class MembershipTest extends TestCase
{
    use RefreshDatabase;

    private Organization $other;
    private Company $otherCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['erp.use_memberships' => true]);

        $this->other = Organization::create(['name' => 'Other Org']);
        $this->otherCompany = Company::provision($this->other, 'Other Co');
    }

    private function user(string $role): User
    {
        return User::where('email', "{$role}@erp.test")->firstOrFail();
    }

    public function test_existing_users_get_a_membership_with_their_old_role(): void
    {
        foreach (array_keys(config('erp.roles')) as $role) {
            if ($role === 'owner') {
                continue; // nobody is seeded as owner
            }
            $m = $this->user($role)->memberships()->with('role')->firstOrFail();
            $this->assertSame($role, $m->role->key);
            $this->assertEqualsCanonicalizing(config("erp.permissions.{$role}"), $m->role->permissionList());
        }
    }

    public function test_backfill_adds_missing_memberships_and_dry_run_changes_nothing(): void
    {
        $sales = $this->user('sales');
        $sales->memberships()->delete();

        $this->artisan('erp:backfill-memberships --dry-run')->assertSuccessful();
        $this->assertSame(0, $sales->memberships()->count());

        $this->artisan('erp:backfill-memberships')->assertSuccessful();
        $this->assertSame(1, $sales->memberships()->count());
    }

    public function test_one_account_in_two_organisations_picks_one_and_has_a_different_role_in_each(): void
    {
        $sales = $this->user('sales');
        Membership::assign($sales, $this->other->id, 'accountant');
        $sales->companies()->attach($this->otherCompany->id);

        // Two organisations and none chosen: sent to the chooser.
        $this->actingAs($sales)->get('/')->assertRedirect(route('organizations.index'));
        $this->get('/organizations')->assertOk()->assertSee('Other Org')->assertSee('Demo Organisation');

        // Demo organisation: Sales may see sales orders, not the journal.
        $this->post('/organizations', ['organization_id' => $sales->organization_id]);
        $this->get('/sales/create')->assertOk();
        $this->get('/accounting/journal')->assertForbidden();

        // Other organisation: the same login is an accountant there.
        $this->post('/organizations', ['organization_id' => $this->other->id])->assertRedirect(route('dashboard'));
        $this->get('/accounting/journal')->assertOk();
        $this->get('/sales/create')->assertForbidden();
    }

    public function test_an_organisation_you_do_not_belong_to_cannot_be_chosen(): void
    {
        $sales = $this->user('sales');
        $this->actingAs($sales)->post('/organizations', ['organization_id' => $this->other->id])->assertForbidden();

        // A disabled membership is the same as none.
        $sales->memberships()->update(['status' => 'disabled']);
        $this->get('/')->assertForbidden();
    }

    public function test_a_company_role_overrides_the_organisation_role(): void
    {
        $sales = $this->user('sales');
        $company = $sales->companies()->firstOrFail();
        $this->actingAs($sales)->get('/accounting/journal')->assertForbidden();

        $sales->companies()->updateExistingPivot($company->id, ['role_id' => Role::system('accountant')->id]);
        $this->get('/accounting/journal')->assertOk();
    }

    public function test_admin_cannot_manage_people_or_companies_of_another_organisation(): void
    {
        $admin = $this->user('admin');
        $outsider = User::factory()->create(['organization_id' => $this->other->id, 'role' => 'sales']);

        $this->actingAs($admin)->get("/users/{$outsider->id}/edit")->assertNotFound();
        $this->put("/companies/{$this->otherCompany->id}/users", ['users' => [$admin->id]])->assertNotFound();
        $this->get('/users')->assertDontSee($outsider->email);
    }

    public function test_changing_a_role_in_the_admin_screen_changes_the_membership(): void
    {
        $admin = $this->user('admin');
        $sales = $this->user('sales');

        $this->actingAs($admin)->put("/users/{$sales->id}", ['name' => $sales->name, 'email' => $sales->email, 'role' => 'warehouse', 'is_active' => 1])->assertRedirect();
        $this->assertSame('warehouse', $sales->memberships()->with('role')->first()->role->key);
        $this->assertSame('warehouse', $sales->fresh()->role);
    }
}
