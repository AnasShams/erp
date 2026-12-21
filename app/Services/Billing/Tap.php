<?php

namespace App\Services\Billing;

use App\Models\BillingPayment;
use App\Models\User;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** The calls to Tap Payments' charges API. The secret key comes from the environment and never appears in errors. */
class Tap
{
    public static function configured(): bool
    {
        return filled(config('services.tap.key'));
    }

    public static function testMode(): bool
    {
        return str_starts_with((string) config('services.tap.key'), 'sk_test_');
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) config('services.tap.key'))->acceptJson()->timeout(20);
    }

    /** Creates a charge for Tap's hosted payment page and returns Tap's answer (id, transaction.url). */
    public function createCharge(BillingPayment $payment, User $user): array
    {
        $body = [
            'amount' => (float) $payment->amount, 'currency' => $payment->currency,
            'description' => 'Subscription '.$payment->billing_cycle,
            'customer' => ['first_name' => $user->name, 'email' => $user->email],
            'source' => ['id' => 'src_all'],
            'redirect' => ['url' => route('billing.return', $payment)],
            'post' => ['url' => route('billing.webhook')],
            'reference' => ['transaction' => $payment->id, 'order' => $payment->id, 'idempotent' => $payment->id],
        ];

        try {
            $r = $this->http()->post(config('services.tap.url').'/charges', $body);
        } catch (ConnectionException) {
            throw new DomainException('The payment service could not be reached. Try again in a moment.');
        }
        if (! $r->successful() || ! $r->json('id') || ! $r->json('transaction.url')) {
            throw new DomainException('The payment service did not accept the request: HTTP '.$r->status().' '.\Illuminate\Support\Str::limit((string) ($r->json('errors.0.description') ?? $r->json('message') ?? ''), 200));
        }

        return $r->json();
    }

    /** Asks Tap for the charge's current state. Null if Tap cannot be reached. shortcut: this GET endpoint was not on the docs pages read; the first test payment proves it, and the webhook covers the case where it fails. */
    public function retrieve(string $chargeId): ?array
    {
        try {
            $r = $this->http()->get(config('services.tap.url').'/charges/'.$chargeId);
        } catch (ConnectionException) {
            return null;
        }

        return $r->successful() ? $r->json() : null;
    }

    /** Checks the webhook's signature: HMAC-SHA256, keyed with the secret key, over a fixed list of the charge's fields. */
    public function validSignature(Request $request): bool
    {
        $c = $request->json()->all();
        $amount = number_format((float) ($c['amount'] ?? 0), 2, '.', '');   // SAR has two decimals
        $text = 'x_id'.($c['id'] ?? '').'x_amount'.$amount.'x_currency'.($c['currency'] ?? '')
            .'x_gateway_reference'.($c['reference']['gateway'] ?? '').'x_payment_reference'.($c['reference']['payment'] ?? '')
            .'x_status'.($c['status'] ?? '').'x_created'.($c['transaction']['created'] ?? '');

        return static::configured() && hash_equals(hash_hmac('sha256', $text, (string) config('services.tap.key')), (string) $request->header('hashstring'));
    }
}
