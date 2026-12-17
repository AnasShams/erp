<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\PlatformUser;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Entitlements;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Phase 4: plans, trials, limits, grace period. */
class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function org(): Organization
    {
        return Organization::firstOrFail();
    }

    private function plan(string $key): Plan
    {
        return Plan::where('key', $key)->firstOrFail();
    }

    private function setPlan(string $key): void
    {
        $this->org()->subscription->update(['plan_id' => $this->plan($key)->id]);
    }

    public function test_every_new_organisation_starts_a_trial_and_the_demo_is_active(): void
    {
        $new = Organization::create(['name' => 'Fresh']);
        $this->assertSame('trialing', $new->subscription->status);
        $this->assertSame('business', $new->subscription->plan->key);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $new->subscription->ends_at->timestamp, 5);

        $this->assertSame('active', $this->org()->subscription->status);
        $this->assertNull($this->org()->subscription->ends_at);
    }

    public function test_the_plan_decides_which_screens_exist(): void
    {
        $admin = User::where('email', 'accountant@erp.test')->firstOrFail();
        $this->actingAs($admin)->get('/accounting/journal')->assertOk();

        $this->setPlan('starter'); // no accounting module
        $this->get('/accounting/journal')->assertForbidden();
        $this->get('/accounting/trial-balance')->assertForbidden();
        $this->get('/sales')->assertOk()->assertDontSee('Journal');

        // It is data: switching the entitlement on in the table is enough, no code involved.
        DB::table('plan_entitlements')->where('plan_id', $this->plan('starter')->id)->where('key', 'module.accounting')->update(['value' => 'true']);
        Entitlements::flush();
        $this->get('/accounting/journal')->assertOk();
    }

    public function test_user_and_company_limits_count_pending_invitations_and_refuse_more(): void
    {
        $this->setPlan('starter'); // 3 people, 1 company
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();
        $this->assertSame(5, Entitlements::used($this->org()->id, 'max_users')); // already over: nothing more may be added

        $this->actingAs($admin)->post('/users', ['name' => 'N', 'email' => 'n@x.test', 'role' => 'sales', 'password' => 'password1'])->assertSessionHasErrors('email');
        $this->post('/invitations', ['email' => 'i@x.test', 'role' => 'sales', 'companies' => [Company::first()->id]])->assertSessionHasErrors('email');
        $this->post('/companies', ['name' => 'Second'])->assertSessionHasErrors('name');
        $this->assertSame(1, $this->org()->companies()->count());

        $this->setPlan('business'); // 25 / 5
        $this->post('/users', ['name' => 'N', 'email' => 'n@x.test', 'role' => 'sales', 'password' => 'password1'])->assertSessionHasNoErrors();
        $this->post('/companies', ['name' => 'Second'])->assertSessionHasNoErrors();
    }

    public function test_after_the_trial_it_is_read_only_for_a_week_then_locked(): void
    {
        $sub = $this->org()->subscription;
        $partners = DB::table('partners')->count();
        $sub->update(['status' => 'trialing', 'ends_at' => now()->subDay()]);
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();

        $this->actingAs($admin)->get('/partners')->assertOk();                       // looking is fine
        $this->post('/partners', ['name' => 'X', 'type' => 'customer'])->assertForbidden(); // changing is not
        $this->get('/partners')->assertSee('look but not change');

        $sub->update(['ends_at' => now()->subDays(8)]);
        $this->get('/partners')->assertForbidden();

        $sub->update(['ends_at' => now()->addDay()]);                                // paid up again
        $this->get('/partners')->assertOk();
        $this->assertSame($partners, DB::table('partners')->count()); // nothing was deleted or added
    }

    public function test_an_organisation_without_a_subscription_is_locked_not_free(): void
    {
        $this->org()->subscription->delete();
        Entitlements::flush();

        $this->actingAs(User::where('email', 'admin@erp.test')->firstOrFail())->get('/')->assertForbidden();
    }

    private function platformOwner(): PlatformUser
    {
        $u = PlatformUser::create(['name' => 'P', 'email' => 'o@platform.test', 'password' => 'a-long-platform-pass', 'role' => 'owner', 'is_active' => true]);

        $u->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now()])->save();

        return $u;
    }

    public function test_platform_owner_changes_a_plan_and_an_organisation_with_history(): void
    {
        $owner = $this->platformOwner();
        $this->post('/platform/login', ['email' => $owner->email, 'password' => 'a-long-platform-pass']);
        $this->post('/platform/challenge', ['code' => Totp::code($owner->mfa_secret, intdiv(now()->timestamp, 30))]);

        $starter = $this->plan('starter');
        $form = ['e' => ['module_sales' => '1', 'module_purchases' => '1', 'module_inventory' => '1', 'module_accounting' => '1', 'max_users' => 'unlimited', 'max_companies' => '2', 'firm_max_clients' => '0', 'max_storage_mb' => '10', 'ai_chat' => '1', 'ai_max_messages' => '50']];
        $this->post("/platform/plans/{$starter->id}", $form)->assertSessionHasNoErrors();
        $this->assertSame('unlimited', $starter->entitlements()['max_users']);
        $this->post("/platform/plans/{$starter->id}", ['e' => ['max_users' => 'lots'] + $form['e']])->assertSessionHasErrors('e.max_users');

        $org = $this->org();
        $this->post("/platform/organizations/{$org->id}/subscription", ['plan_id' => $starter->id, 'status' => 'cancelled', 'billing_cycle' => 'annual', 'ends_at' => '2030-01-31'])->assertRedirect();
        $org->refresh()->load('subscription');
        $this->assertSame('cancelled', $org->subscription->status);
        $this->assertNotNull($org->subscription->cancelled_at);
        $this->assertSame('annual', $org->subscription->billing_cycle);
        $this->assertDatabaseHas('subscription_events', ['organization_id' => $org->id, 'type' => 'subscription_changed', 'platform_user_id' => $owner->id]);
        $this->get("/platform/organizations/{$org->id}")->assertOk()->assertSee('Save subscription')->assertSee('5 of unlimited');
        $this->get('/platform/plans')->assertOk()->assertSee('Starter');
    }

    public function test_organisation_admin_sees_plan_and_usage_but_others_do_not(): void
    {
        $this->actingAs(User::where('email', 'admin@erp.test')->firstOrFail())->get('/subscription')->assertOk()->assertSee('Business')->assertSee('5 of 25');
        $this->actingAs(User::where('email', 'sales@erp.test')->firstOrFail())->get('/subscription')->assertForbidden();
    }
}
