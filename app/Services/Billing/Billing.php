<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Pay for a plan: start a payment, send the person to Tap, and change the subscription only when Tap says the money was taken. */
class Billing
{
    private const FAILED = ['DECLINED', 'FAILED', 'CANCELLED', 'ABANDONED', 'VOID', 'TIMEDOUT', 'RESTRICTED'];

    public function __construct(private Tap $tap) {}

    /** @return string the address of Tap's payment page */
    public function checkout(Organization $org, Plan $plan, string $cycle, User $user): string
    {
        $price = $cycle === 'yearly' ? $plan->price_yearly : $plan->price_monthly;
        if (! Tap::configured() || $price === null || (float) $price <= 0) {
            throw new DomainException('This plan cannot be paid for online. Contact us.');
        }

        $payment = BillingPayment::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'billing_cycle' => $cycle, 'amount' => $price,
            'currency' => config('services.tap.currency'), 'created_by' => $user->id]);
        $charge = $this->tap->createCharge($payment, $user);
        $payment->update(['tap_charge_id' => $charge['id'], 'tap_status' => $charge['status'] ?? null]);

        return $charge['transaction']['url'];
    }

    /** Applies what Tap says about a charge. Safe to call again and again: only a pending payment changes. */
    public function settle(BillingPayment $payment, array $charge): BillingPayment
    {
        return DB::transaction(function () use ($payment, $charge) {
            $payment = BillingPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $status = strtoupper((string) ($charge['status'] ?? ''));
            if ($payment->status !== 'pending' || ($charge['id'] ?? null) !== $payment->tap_charge_id) {
                return $payment;
            }

            if ($status === 'CAPTURED') {
                // The amount must be what we asked for, or someone is feeding us a different charge.
                if (round((float) ($charge['amount'] ?? 0), 2) !== round((float) $payment->amount, 2) || ($charge['currency'] ?? '') !== $payment->currency) {
                    $payment->update(['status' => 'failed', 'tap_status' => $status, 'message' => 'The amount paid does not match.']);

                    return $payment;
                }
                $this->activate($payment);
                // shortcut: the next number is the highest plus one; the unique column makes a rare clash fail loudly (the webhook is retried), upgrade to a database sequence if payments become frequent.
                $last = (int) substr((string) BillingPayment::whereNotNull('receipt_number')->max('receipt_number'), 5);
                $payment->update(['status' => 'paid', 'tap_status' => $status, 'paid_at' => now(), 'receipt_number' => sprintf('RCPT-%06d', $last + 1)]);
            } elseif (in_array($status, self::FAILED, true)) {
                $payment->update(['status' => 'failed', 'tap_status' => $status, 'message' => $charge['response']['message'] ?? $status]);
            } else {
                $payment->update(['tap_status' => $status ?: $payment->tap_status]);   // still in progress
            }

            return $payment;
        });
    }

    /** One period more, counted from the current end if it is still ahead (paying early loses nothing). */
    private function activate(BillingPayment $payment): void
    {
        $sub = Subscription::where('organization_id', $payment->organization_id)->firstOrFail();
        $from = $sub->ends_at && $sub->ends_at->isFuture() && $sub->status === 'active' ? $sub->ends_at : now();
        $ends = $payment->billing_cycle === 'yearly' ? $from->copy()->addYear() : $from->copy()->addMonth();

        $sub->update(['plan_id' => $payment->plan_id, 'status' => 'active', 'billing_cycle' => $payment->billing_cycle, 'ends_at' => $ends, 'cancelled_at' => null]);
        $payment->period_ends_at = $ends;
        Subscription::log($payment->organization_id, 'payment_received', ['payment' => $payment->id, 'plan' => $payment->plan_id, 'cycle' => $payment->billing_cycle, 'amount' => $payment->amount, 'ends_at' => $ends->toDateString()]);
    }
}
