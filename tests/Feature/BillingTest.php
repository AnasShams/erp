<?php

namespace Tests\Feature;

use App\Models\BillingPayment;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Paying for a plan with Tap Payments (test mode). Tap's answers are faked; the signature recipe is Tap's documented one. */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk_test_unit_test_key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['services.tap.key' => self::KEY]);
        Plan::where('key', 'business')->update(['price_monthly' => '99.00', 'price_yearly' => '990.00']);
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
    }

    private function plan(): Plan
    {
        return Plan::where('key', 'business')->firstOrFail();
    }

    private function org(): Organization
    {
        return Organization::firstOrFail();
    }

    private function charge(string $status = 'CAPTURED', string $amount = '99.00'): array
    {
        return ['id' => 'chg_TS01', 'status' => $status, 'amount' => (float) $amount, 'currency' => 'SAR', 'reference' => ['gateway' => 'gw1', 'payment' => 'pay1'],
            'transaction' => ['created' => '1700000000000', 'url' => 'https://checkout.example/pay'], 'response' => ['message' => $status === 'DECLINED' ? 'Declined by the bank' : 'Captured']];
    }

    private function started(string $cycle = 'monthly'): BillingPayment
    {
        Http::fake(['https://api.tap.company/v2/charges' => Http::response($this->charge('INITIATED', $cycle === 'yearly' ? '990.00' : '99.00'), 200)]);
        $this->post(route('billing.checkout'), ['plan_id' => $this->plan()->id, 'cycle' => $cycle])->assertRedirect('https://checkout.example/pay');

        return BillingPayment::firstOrFail();
    }

    private function sign(array $c, string $key = self::KEY): string
    {
        $text = 'x_id'.$c['id'].'x_amount'.number_format($c['amount'], 2, '.', '').'x_currency'.$c['currency'].'x_gateway_reference'.$c['reference']['gateway']
            .'x_payment_reference'.$c['reference']['payment'].'x_status'.$c['status'].'x_created'.$c['transaction']['created'];

        return hash_hmac('sha256', $text, $key);
    }

    public function test_checkout_sends_the_person_to_tap_and_changes_nothing_until_paid(): void
    {
        $before = $this->org()->subscription->ends_at;
        $payment = $this->started();

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer '.self::KEY) && $r['amount'] === 99.0 && $r['currency'] === 'SAR'
            && $r['source']['id'] === 'src_all' && str_contains($r['redirect']['url'], '/billing/return/') && str_ends_with($r['post']['url'], '/billing/webhook'));
        $this->assertSame('pending', $payment->status);
        $this->assertSame('chg_TS01', $payment->tap_charge_id);
        $this->assertSame($before, $this->org()->subscription->fresh()->ends_at);
    }

    public function test_coming_back_from_tap_confirms_the_charge_with_tap_and_extends_the_plan(): void
    {
        $payment = $this->started();
        Http::fake(['https://api.tap.company/v2/charges/chg_TS01' => Http::response($this->charge())]);

        $this->get(route('billing.return', $payment))->assertRedirect(route('subscription.show'))->assertSessionHas('success');

        $payment = $payment->fresh();
        $sub = $this->org()->subscription->fresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('active', $sub->status);
        $this->assertSame($this->plan()->id, $sub->plan_id);
        $this->assertSame('monthly', $sub->billing_cycle);
        $this->assertTrue($sub->ends_at->equalTo($payment->period_ends_at));
        $this->assertDatabaseHas('subscription_events', ['organization_id' => $this->org()->id, 'type' => 'payment_received']);
    }

    public function test_a_signed_webhook_settles_once_and_a_repeat_changes_nothing(): void
    {
        $payment = $this->started('yearly');
        $c = $this->charge('CAPTURED', '990.00');

        $this->postJson(route('billing.webhook'), $c, ['hashstring' => $this->sign($c)])->assertNoContent();
        $ends = $this->org()->subscription->fresh()->ends_at;
        $this->postJson(route('billing.webhook'), $c, ['hashstring' => $this->sign($c)])->assertNoContent();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertTrue($this->org()->subscription->fresh()->ends_at->equalTo($ends));
        $this->assertTrue($ends->greaterThan(now()->addMonths(11)));
    }

    public function test_a_webhook_with_a_wrong_signature_is_refused(): void
    {
        $payment = $this->started();
        $c = $this->charge();

        $this->postJson(route('billing.webhook'), $c, ['hashstring' => $this->sign($c, 'another_key')])->assertForbidden();
        $this->postJson(route('billing.webhook'), $c)->assertForbidden();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_a_charge_for_a_different_amount_does_not_activate_the_plan(): void
    {
        $payment = $this->started();
        $c = $this->charge('CAPTURED', '1.00');

        $this->postJson(route('billing.webhook'), $c, ['hashstring' => $this->sign($c)])->assertNoContent();

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertNull($this->org()->subscription->fresh()->ends_at);   // the demo organisation has no end date; a wrong amount must not give it one
    }

    public function test_a_declined_payment_is_recorded_and_the_plan_is_untouched(): void
    {
        $payment = $this->started();
        $before = $this->org()->subscription->ends_at;
        Http::fake(['https://api.tap.company/v2/charges/chg_TS01' => Http::response($this->charge('DECLINED'))]);

        $this->get(route('billing.return', $payment))->assertRedirect(route('subscription.show'))->assertSessionHas('error');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('Declined by the bank', $payment->fresh()->message);
        $this->assertSame($before, $this->org()->subscription->fresh()->ends_at);
    }

    public function test_paying_before_the_end_adds_a_period_after_the_current_end(): void
    {
        $this->org()->subscription->update(['status' => 'active', 'ends_at' => now()->addDays(10)]);
        $end = $this->org()->subscription->fresh()->ends_at;
        $payment = $this->started();
        Http::fake(['https://api.tap.company/v2/charges/chg_TS01' => Http::response($this->charge())]);

        $this->get(route('billing.return', $payment));

        $this->assertTrue($this->org()->subscription->fresh()->ends_at->equalTo($end->copy()->addMonth()));
    }

    public function test_a_paid_payment_gets_a_numbered_receipt_pdf_that_only_its_organisation_can_open(): void
    {
        $first = $this->started();
        $this->assertNull($first->receipt_number);
        $this->get(route('billing.receipt', $first))->assertNotFound();   // not paid yet

        Http::fake(['https://api.tap.company/v2/charges/chg_TS01' => Http::response($this->charge())]);
        $this->get(route('billing.return', $first));
        $this->assertSame('RCPT-000001', $first->fresh()->receipt_number);

        $r = $this->get(route('billing.receipt', $first))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $second = BillingPayment::create(['organization_id' => $this->org()->id, 'plan_id' => $this->plan()->id, 'billing_cycle' => 'monthly', 'amount' => '99.00', 'currency' => 'SAR', 'tap_charge_id' => 'chg_TS02']);
        $this->billing()->settle($second, ['id' => 'chg_TS02', 'status' => 'CAPTURED', 'amount' => 99.0, 'currency' => 'SAR']);
        $this->assertSame('RCPT-000002', $second->fresh()->receipt_number);

        $first->update(['organization_id' => Organization::create(['name' => 'Other', 'status' => 'active'])->id]);
        $this->get(route('billing.receipt', $first))->assertNotFound();
    }

    private function billing(): \App\Services\Billing\Billing
    {
        return app(\App\Services\Billing\Billing::class);
    }

    public function test_an_unpriced_plan_or_a_missing_key_cannot_be_paid_online(): void
    {
        Plan::where('key', 'business')->update(['price_monthly' => null]);
        Http::fake();
        $this->post(route('billing.checkout'), ['plan_id' => $this->plan()->id, 'cycle' => 'monthly'])->assertSessionHasErrors('billing');

        Plan::where('key', 'business')->update(['price_monthly' => '99.00']);
        config(['services.tap.key' => null]);
        $this->post(route('billing.checkout'), ['plan_id' => $this->plan()->id, 'cycle' => 'monthly'])->assertSessionHasErrors('billing');

        Http::assertNothingSent();
        $this->assertSame(0, BillingPayment::count());
    }

    public function test_an_ended_trial_can_still_open_the_payment_screen_and_pay(): void
    {
        $this->org()->subscription->update(['status' => 'trialing', 'ends_at' => now()->subDays(30)]);   // locked: past the grace week

        $this->get(route('subscription.show'))->assertOk()->assertSee('Choose a plan')->assertSee('Test mode');
        $this->get(route('invoices.index'))->assertForbidden();
        $this->started();
    }

    public function test_someone_elses_payment_cannot_be_opened(): void
    {
        $payment = $this->started();
        $other = Organization::create(['name' => 'Other', 'status' => 'active']);
        $payment->update(['organization_id' => $other->id]);

        $this->get(route('billing.return', $payment))->assertNotFound();
    }

    public function test_only_people_who_manage_the_organisation_can_start_a_payment(): void
    {
        $this->actingAs(User::where('role', 'sales')->firstOrFail());
        Http::fake();

        $this->post(route('billing.checkout'), ['plan_id' => $this->plan()->id, 'cycle' => 'monthly'])->assertForbidden();
    }
}
