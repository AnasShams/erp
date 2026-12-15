<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invitation;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Phase 2: signup, email verification, invitations. */
class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function signup(array $over = [])
    {
        return $this->post('/register', $over + [
            'name' => 'Nora Owner', 'email' => 'Nora@Shop.test', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1',
            'organization' => 'Nora Shop', 'company' => 'Nora Shop LLC',
        ]);
    }

    public function test_signup_creates_organisation_company_and_owner_who_must_verify_first(): void
    {
        Notification::fake();
        $this->signup()->assertRedirect(route('login'));

        $user = User::where('email', 'nora@shop.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->assertSame('owner', $user->memberships()->with('role')->first()->role->key);
        $company = Company::where('name', 'Nora Shop LLC')->firstOrFail();
        \App\Support\Tenant::run($company, fn () => $this->assertSame(12, \App\Models\Account::count())); // seen through row-level security too

        // Signed in but unverified: held at the notice page.
        $this->actingAs($user)->get('/')->assertRedirect(route('verification.notice'));

        // The emailed link works (even signed out) once, a tampered one never.
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        auth()->logout();
        $this->get($url.'x')->assertForbidden();
        $this->get($url)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh())->get('/')->assertOk();
        $this->get('/users/create')->assertOk(); // the owner can manage people AND trade
        $this->get('/sales/create')->assertOk();
    }

    public function test_signup_with_a_taken_email_answers_the_same_and_creates_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $orgs = Organization::count();

        $this->signup(['email' => 'admin@erp.test'])->assertRedirect(route('login'))->assertSessionHas('success');

        $this->assertSame($orgs, Organization::count());
        Notification::assertSentTo(User::where('email', 'admin@erp.test')->first(), ResetPassword::class);
    }

    public function test_the_notice_after_signup_is_visible_on_the_signed_out_sign_in_page(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();

        $this->followingRedirects()->signup(['email' => 'admin@erp.test'])->assertSee('Check your email');
    }

    public function test_editing_yourself_needs_no_role_and_cannot_change_role_or_status(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@erp.test')->first();

        $this->actingAs($admin)->get("/users/{$admin->id}/edit")->assertOk()->assertSee('cannot be changed')->assertDontSee('name="is_active"', false);
        $this->put("/users/{$admin->id}", ['name' => 'Renamed', 'email' => $admin->email])->assertRedirect(route('users.index'));

        $admin->refresh();
        $this->assertSame(['Renamed', 'admin', true], [$admin->name, $admin->role, (bool) $admin->is_active]);
    }

    public function test_weak_passwords_are_refused(): void
    {
        $this->signup(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    private function admin(): User
    {
        $this->seed(DatabaseSeeder::class);

        return User::where('email', 'admin@erp.test')->firstOrFail();
    }

    private function invite(User $admin, string $email, string $role = 'sales'): string
    {
        Notification::fake();
        $this->actingAs($admin)->post('/invitations', ['email' => $email, 'role' => $role, 'companies' => [Company::first()->id]])->assertSessionHasNoErrors();
        $token = null;
        Notification::assertSentOnDemand(InvitationNotification::class, function ($n, $channels, $notifiable) use (&$token) {
            preg_match('#accept/(\w+)#', (new \ReflectionProperty($n, 'url'))->getValue($n), $m);
            $token = $m[1];

            return true;
        });

        return $token;
    }

    public function test_a_new_person_accepts_an_invitation_once(): void
    {
        $admin = $this->admin();
        $token = $this->invite($admin, 'New@Staff.test');
        $this->assertNotSame($token, Invitation::first()->token_hash); // only the hash is stored

        auth()->logout();
        $this->get("/invitations/accept/{$token}")->assertOk()->assertSee('Create my account');
        $this->post("/invitations/accept/{$token}", ['name' => 'Nia', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])
            ->assertRedirect(route('dashboard'));

        $user = User::where('email', 'new@staff.test')->firstOrFail();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('sales', $user->memberships()->with('role')->first()->role->key);
        $this->assertSame(1, $user->companies()->count());
        $this->get('/sales/create')->assertOk();

        // Used links are dead.
        auth()->logout();
        $this->get("/invitations/accept/{$token}")->assertNotFound();
        $this->post("/invitations/accept/{$token}", ['name' => 'X', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertNotFound();
    }

    public function test_resend_replaces_the_link_and_revoke_or_expiry_kills_it(): void
    {
        $admin = $this->admin();
        $old = $this->invite($admin, 'late@staff.test');
        $inv = Invitation::firstOrFail();

        Notification::fake();
        $this->actingAs($admin)->post("/invitations/{$inv->id}/resend")->assertRedirect();
        $this->get("/invitations/accept/{$old}")->assertNotFound(); // the old link stopped working

        $inv->refresh()->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->assertSame('expired', $inv->status());

        $fresh = $this->invite($admin, 'late@staff.test'); // a new invitation replaces the open one
        $this->get("/invitations/accept/{$fresh}")->assertOk();
        $this->post('/invitations/'.Invitation::latest('id')->first()->id.'/revoke')->assertRedirect();
        auth()->logout();
        $this->get("/invitations/accept/{$fresh}")->assertNotFound();
    }

    public function test_an_existing_account_must_be_signed_in_as_that_email_to_accept(): void
    {
        $admin = $this->admin();
        $other = Organization::create(['name' => 'Other Org']);
        $otherCompany = Company::provision($other, 'Other Co');
        $person = User::factory()->create(['organization_id' => $other->id, 'role' => 'sales', 'email' => 'both@orgs.test']);
        $stranger = User::factory()->create(['organization_id' => $other->id, 'role' => 'sales']);

        $token = $this->invite($admin, 'both@orgs.test', 'accountant');
        auth()->logout();

        $this->get("/invitations/accept/{$token}")->assertSee('Sign in with it');
        $this->actingAs($stranger)->post("/invitations/accept/{$token}")->assertForbidden(); // someone else's session cannot take it
        $this->assertSame(0, $stranger->memberships()->where('organization_id', $admin->organization_id)->count());

        $this->actingAs($person)->post("/invitations/accept/{$token}")->assertRedirect(route('dashboard'));
        $this->assertEqualsCanonicalizing([$other->id, $admin->organization_id], $person->memberships()->pluck('organization_id')->all());
        $this->assertSame('sales', $person->fresh()->role); // home organisation untouched
    }

    public function test_invitations_stay_inside_the_admins_organisation_and_need_permission(): void
    {
        $admin = $this->admin();
        $theirs = Company::provision(Organization::create(['name' => 'Other Org']), 'Other Co');

        $this->actingAs($admin)->post('/invitations', ['email' => 'a@b.test', 'role' => 'sales', 'companies' => [$theirs->id]])->assertSessionHasErrors('companies.0');
        $this->post('/invitations', ['email' => 'a@b.test', 'role' => 'owner', 'companies' => [Company::first()->id]])->assertSessionHasErrors('role');
        $this->post('/invitations', ['email' => 'admin@erp.test', 'role' => 'sales', 'companies' => [Company::first()->id]])->assertSessionHasErrors('email'); // already a member

        $sales = User::where('email', 'sales@erp.test')->firstOrFail();
        $this->actingAs($sales)->get('/invitations')->assertForbidden();
    }
}
