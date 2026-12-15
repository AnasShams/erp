<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\PlatformAuditLog;
use App\Models\PlatformUser;
use App\Models\User;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 3: the platform owner portal. */
class PlatformTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-platform-pass';

    private function staff(string $role = 'owner', bool $enrolled = true): PlatformUser
    {
        $user = PlatformUser::create(['name' => 'P', 'email' => "{$role}@platform.test", 'password' => self::PASSWORD, 'role' => $role, 'is_active' => true]);
        if ($enrolled) {
            $user->forceFill(['mfa_secret' => Totp::newSecret(), 'mfa_confirmed_at' => now()])->save();
        }

        return $user;
    }

    /** Both steps, the way a person does it. */
    private function signIn(PlatformUser $user): void
    {
        $this->post('/platform/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('platform.challenge'));
        $this->post('/platform/challenge', ['code' => Totp::code($user->fresh()->mfa_secret, intdiv(now()->timestamp, 30))])->assertRedirect(route('platform.organizations'));
    }

    public function test_totp_matches_the_published_test_vectors(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // ASCII "12345678901234567890"
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertNull(Totp::verify($secret, '000000', 59));
    }

    public function test_the_password_alone_never_opens_the_portal(): void
    {
        $user = $this->staff();
        $this->post('/platform/login', ['email' => $user->email, 'password' => self::PASSWORD]);

        $this->get('/platform')->assertRedirect(route('platform.login'));
        $this->post('/platform/challenge', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->get('/platform')->assertRedirect(route('platform.login'));
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'mfa_failed']);
    }

    public function test_a_code_works_once_and_wrong_passwords_are_logged(): void
    {
        $user = $this->staff();
        $this->post('/platform/login', ['email' => $user->email, 'password' => 'wrong-wrong-wrong'])->assertSessionHasErrors('email');
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'login_failed']);

        $this->signIn($user);
        $this->post('/platform/logout');

        // The same code again (same 30-second step) is a replay.
        $this->post('/platform/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/platform/challenge', ['code' => Totp::code($user->fresh()->mfa_secret, intdiv(now()->timestamp, 30))])->assertSessionHasErrors('code');
    }

    public function test_first_sign_in_forces_authenticator_setup(): void
    {
        $user = $this->staff('owner', enrolled: false);
        $this->post('/platform/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('platform.setup'));
        $this->get('/platform')->assertRedirect(route('platform.login')); // not in yet

        $this->get('/platform/setup')->assertOk();
        $secret = session('platform.setup_secret');
        $this->post('/platform/setup', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/platform/setup', ['code' => Totp::code($secret, intdiv(now()->timestamp, 30))])->assertRedirect(route('platform.organizations'));

        $this->assertNotNull($user->fresh()->mfa_confirmed_at);
        $this->get('/platform')->assertOk();
    }

    public function test_the_two_worlds_are_separate(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();

        $this->actingAs($admin)->get('/platform')->assertRedirect(route('platform.login')); // even a tenant admin
        $this->get('/platform/users')->assertRedirect(route('platform.login'));

        auth()->logout();
        $this->signIn($this->staff());
        $this->get('/')->assertRedirect(route('login')); // platform staff are not tenant users
    }

    public function test_owner_sees_everyone_and_support_cannot_change_anything(): void
    {
        $this->seed(DatabaseSeeder::class);
        $org = Organization::first();

        $this->signIn($this->staff('support'));
        $this->get('/platform')->assertOk()->assertSee('Demo Organisation');
        $this->get("/platform/organizations/{$org->id}")->assertOk()->assertSee('admin@erp.test')->assertDontSee('Suspend');
        $this->get('/platform/users?q=sales')->assertOk()->assertSee('sales@erp.test');
        $this->post("/platform/organizations/{$org->id}/status", ['status' => 'suspended', 'reason' => 'x'])->assertForbidden();
        $this->assertSame('active', $org->fresh()->status);
    }

    public function test_suspending_an_organisation_locks_its_people_out_and_is_audited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $org = Organization::first();
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();
        $this->actingAs($admin)->get('/')->assertOk();
        auth()->logout();

        $owner = $this->staff();
        $this->signIn($owner);
        $this->post("/platform/organizations/{$org->id}/status", ['status' => 'suspended'])->assertSessionHasErrors('reason');
        $this->post("/platform/organizations/{$org->id}/status", ['status' => 'suspended', 'reason' => 'unpaid'])->assertRedirect();
        $this->assertDatabaseHas('platform_audit_logs', ['action' => 'org_suspended', 'target_id' => $org->id, 'platform_user_id' => $owner->id]);
        $this->post('/platform/logout');

        foreach ([false, true] as $memberships) {
            config(['erp.use_memberships' => $memberships]);
            $this->actingAs($admin)->get('/')->assertForbidden();
        }

        $this->travel(60)->seconds(); // the last code is spent; wait for the next one
        $this->signIn($owner);
        $this->post("/platform/organizations/{$org->id}/status", ['status' => 'active'])->assertRedirect();
        $this->post('/platform/logout');
        $this->actingAs($admin)->get('/')->assertOk();
    }

    public function test_a_disabled_platform_account_is_thrown_out_at_once(): void
    {
        $user = $this->staff();
        $this->signIn($user);
        $this->get('/platform')->assertOk();

        $user->update(['is_active' => false]);
        $this->app['auth']->forgetGuards(); // a real next request loads the account afresh
        $this->get('/platform')->assertRedirect(route('platform.login'));
    }

    public function test_bootstrap_creates_one_owner_only_when_none_exists(): void
    {
        config(['erp.platform_owner' => ['email' => 'First@Owner.test', 'password' => 'a-very-long-password']]);

        $this->artisan('platform:bootstrap')->assertSuccessful();
        $this->artisan('platform:bootstrap')->assertSuccessful();

        $this->assertSame(1, PlatformUser::count());
        $this->assertSame('owner', PlatformUser::first()->role);
        $this->assertNull(PlatformUser::first()->mfa_confirmed_at); // must still enrol
    }
}
