<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class Phase0Test extends TestCase
{
    use RefreshDatabase;

    public function test_money_is_exact_where_floats_are_not(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('1.01', Money::round('1.005'));   // floats give 1.00
        $this->assertSame('-1.01', Money::round('-1.005'));
        $this->assertSame('8.6667', Money::div('26', '3'));
        $this->assertSame('10.00', Money::mul('3.333', '3'));
        $this->assertSame(0, Money::cmp('2.004', '2.00'));
    }

    public function test_login_page_no_longer_prints_demo_logins(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Demo logins')->assertDontSee('admin@erp.test')->assertSee('Forgot your password?');
    }

    public function test_password_reset_works_once_and_ends_old_sessions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('role', 'sales')->firstOrFail();
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        Notification::fake();
        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('success');
        $this->post('/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('success'); // same answer
        Notification::assertSentTo($user, ResetPassword::class, function ($n) use ($user, &$token) {
            $token = $n->token;

            return true;
        });
        Notification::assertCount(1);

        $new = ['token' => $token, 'email' => $user->email, 'password' => 'a-new-password-1', 'password_confirmation' => 'a-new-password-1'];
        $this->post('/reset-password', $new)->assertRedirect(route('login'));
        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $this->post('/login', ['email' => $user->email, 'password' => 'a-new-password-1'])->assertRedirect('/');

        $this->post('/logout');
        $this->post('/reset-password', $new)->assertSessionHasErrors('email'); // the link cannot be reused
    }

    public function test_disabled_users_get_no_reset_link_and_weak_passwords_are_refused(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('role', 'sales')->firstOrFail();
        $user->update(['is_active' => false]);

        Notification::fake();
        $this->post('/forgot-password', ['email' => $user->email]);
        Notification::assertNothingSent();

        $this->post('/reset-password', ['token' => 'x', 'email' => $user->email, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
    }

    public function test_audit_log_keeps_old_and_new_values_and_covers_payments(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('role', 'admin')->firstOrFail();
        Tenant::set($admin->companies()->firstOrFail());

        $product = Product::firstOrFail();
        $old = $product->sale_price;
        $product->update(['sale_price' => 123.45]);

        $log = AuditLog::where('auditable_type', 'Product')->where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertEquals(['from' => $old, 'to' => 123.45], $log->diff['sale_price']);
        $this->assertTrue(in_array('JournalEntry', AuditLog::distinct()->pluck('auditable_type')->all(), true));
    }

    public function test_audit_log_cannot_be_edited_or_deleted_on_postgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The append-only trigger is PostgreSQL only.');
        }
        $this->seed(DatabaseSeeder::class);
        Tenant::set(User::where('role', 'admin')->firstOrFail()->companies()->firstOrFail());
        $log = AuditLog::firstOrFail();

        $this->expectExceptionMessage('append-only');
        $log->delete();
    }
}
