<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PlatformUser;
use App\Models\SupportGrant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 7: platform staff see an organisation only while its own owner has opened a time-boxed, read-only window. */
class SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;
    private User $admin;
    private PlatformUser $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['erp.use_memberships' => true]);
        $this->org = Organization::firstOrFail();
        $this->admin = User::where('email', 'admin@erp.test')->firstOrFail();
        $this->staff = PlatformUser::create(['name' => 'Sam Support', 'email' => 's@platform.test', 'password' => 'a-long-platform-pass', 'role' => 'support', 'is_active' => true]);
        $this->staff->forceFill(['mfa_secret' => 'X', 'mfa_confirmed_at' => now()])->save();
    }

    private function open(int $hours = 24): SupportGrant
    {
        $this->actingAs($this->admin)->post('/support', ['hours' => $hours, 'note' => 'help'])->assertSessionHasNoErrors();

        return SupportGrant::firstOrFail();
    }

    private function enter(SupportGrant $grant)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $response = $this->actingAs($this->staff, 'platform')->post("/platform/organizations/{$this->org->id}/support/{$grant->id}/enter");
        \Illuminate\Support\Facades\Auth::shouldUse('web'); // actingAs switched the default guard; real browsers keep web

        return $response;
    }

    public function test_no_grant_means_no_way_in(): void
    {
        $expired = SupportGrant::create(['organization_id' => $this->org->id, 'expires_at' => now()->subMinute()]);
        $this->enter($expired)->assertNotFound();
        $this->get('/products')->assertRedirect(); // nothing was entered, so still not signed in to the tenant
    }

    public function test_with_a_grant_staff_can_look_but_not_change_or_manage(): void
    {
        $grant = $this->open();
        $this->enter($grant)->assertRedirect(route('dashboard'));

                $this->get('/products')->assertOk()->assertSee('Support view of')->assertSee('read-only');
        $this->post('/products', ['sku' => 'S', 'name' => 'S', 'unit' => 'pc', 'sale_price' => 1, 'reorder_level' => 0])->assertForbidden();
        $this->get('/users')->assertForbidden();
        $this->get('/audit')->assertForbidden();
        $this->get('/support')->assertForbidden();
    }

    public function test_every_page_is_recorded_and_the_owner_sees_it(): void
    {
        $grant = $this->open();
        $this->enter($grant);
        $this->get('/products')->assertOk();

        $this->assertDatabaseHas('support_access_log', ['grant_id' => $grant->id, 'platform_user_id' => $this->staff->id, 'action' => 'GET /products']);
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'support_enter', 'platform_user_id' => $this->staff->id]);

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin)->get('/support')->assertOk()->assertSee('GET /products')->assertSee('Sam Support');
    }

    public function test_closing_or_expiry_ends_it_on_the_next_click(): void
    {
        $grant = $this->open();
        $this->enter($grant);
        $this->get('/products')->assertOk();

        $grant->update(['expires_at' => now()->subSecond()]);
        $this->get('/products')->assertRedirect(route('platform.organizations'));
        $this->app['auth']->forgetGuards(); // a new request in a real browser starts with no stand-in user
        $this->get('/products')->assertRedirect(); // and the session no longer carries it

        $grant->update(['expires_at' => now()->addHour()]);
        $this->enter($grant);
        $grant->forceFill(['revoked_at' => now()])->save();
        $this->get('/products')->assertRedirect(route('platform.organizations'));
    }

    public function test_a_disabled_staff_account_loses_access_at_once(): void
    {
        $grant = $this->open();
        $this->enter($grant);
        $this->staff->update(['is_active' => false]);

        $this->get('/products')->assertRedirect();
        $this->get('/products')->assertRedirect(); // never a tenant page
    }

    public function test_only_the_owning_organisation_can_open_or_close_its_window_and_hours_are_capped(): void
    {
        $grant = $this->open();
        $other = Organization::create(['name' => 'Other']);
        $stranger = User::factory()->create(['organization_id' => $other->id, 'role' => 'admin', 'is_active' => true]);
        $other->companies()->exists() || \App\Models\Company::provision($other, 'O');
        $stranger->companies()->attach($other->companies()->first()->id);

        $this->actingAs($this->admin)->post('/support', ['hours' => 500])->assertSessionHasErrors('hours');
        $this->actingAs($stranger)->post("/support/{$grant->id}/revoke")->assertNotFound();
        $this->assertNull($grant->fresh()->revoked_at);
    }
}
