<?php

namespace App\Http\Controllers;

use App\Models\BillingPayment;
use App\Models\Plan;
use App\Services\Billing\Billing;
use App\Services\Billing\Tap;
use DomainException;
use Illuminate\Http\Request;

/** Paying for a plan with Tap. The return page and the webhook both end in Billing::settle, so whichever arrives first wins and the other changes nothing. */
class BillingController extends Controller
{
    public function checkout(Request $request, Billing $billing)
    {
        $data = $request->validate(['plan_id' => 'required|exists:plans,id', 'cycle' => 'required|in:monthly,yearly']);
        $user = $request->user();

        try {
            $url = $billing->checkout(\App\Models\Organization::findOrFail($user->currentOrganizationId()), Plan::findOrFail($data['plan_id']), $data['cycle'], $user);
        } catch (DomainException $e) {
            return back()->withErrors(['billing' => __($e->getMessage())]);
        }

        return redirect()->away($url);
    }

    /** The receipt for a payment that went through, as a PDF. It is a receipt, not a tax invoice. */
    public function receipt(Request $request, BillingPayment $payment)
    {
        abort_unless($payment->organization_id === $request->user()->currentOrganizationId() && $payment->status === 'paid' && $payment->receipt_number, 404);
        $payment->load('plan');
        $org = \App\Models\Organization::findOrFail($payment->organization_id);
        $payer = \App\Models\User::find($payment->created_by);
        $from = $payment->billing_cycle === 'yearly' ? $payment->period_ends_at->copy()->subYear() : $payment->period_ends_at->copy()->subMonth();

        return \App\Support\Pdf::download(view('billing.receipt', ['payment' => $payment, 'org' => $org, 'payer' => $payer, 'from' => $from, 'issuer' => config('services.billing_issuer')])->render(), $payment->receipt_number);
    }

    /** Where Tap sends the person back to. We ask Tap for the result ourselves instead of trusting the address. */
    public function return(Request $request, BillingPayment $payment, Billing $billing, Tap $tap)
    {
        abort_unless($payment->organization_id === $request->user()->currentOrganizationId(), 404);

        if ($payment->status === 'pending' && $payment->tap_charge_id && ($charge = $tap->retrieve($payment->tap_charge_id))) {
            $payment = $billing->settle($payment, $charge);
        }

        return match ($payment->status) {
            'paid' => redirect()->route('subscription.show')->with('success', 'Payment received. Your plan is active.'),
            'failed' => redirect()->route('subscription.show')->with('error', 'The payment did not go through. Nothing was charged to your plan; you can try again.'),
            default => redirect()->route('subscription.show')->with('success', 'We are confirming your payment with the bank. Refresh this page in a minute.'),
        };
    }

    /** Tap calls this when a payment finishes, even if the person closed the browser. Only a correctly signed call is believed. */
    public function webhook(Request $request, Billing $billing, Tap $tap)
    {
        abort_unless($tap->validSignature($request), 403);

        if ($payment = BillingPayment::where('tap_charge_id', $request->json('id'))->first()) {
            $billing->settle($payment, $request->json()->all());
        }

        return response()->noContent();
    }
}
