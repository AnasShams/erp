<?php

namespace App\Services\Zatca;

use App\Models\CreditNote;
use App\Models\EinvoiceDocument;
use App\Models\EinvoiceUnit;
use App\Models\Invoice;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ZATCA Phase 2, step 5: every customer invoice and credit note is queued when it is made, then signed, chained and sent in order.
 * A ZATCA outage never blocks selling: the document stays pending and is retried.
 * Statuses: pending (waiting or being retried), blocked (cannot be built, fix the data), cleared / reported (accepted), rejected (ZATCA said no).
 */
class Einvoicing
{
    public static function active(): ?EinvoiceUnit
    {
        $unit = EinvoiceUnit::first();

        return $unit?->status === 'active' ? $unit : null;
    }

    /** Called when a customer invoice or credit note is created; does nothing for companies not registered with ZATCA. */
    public static function queue(Invoice|CreditNote $doc): void
    {
        $invoice = $doc instanceof CreditNote ? $doc->invoice : $doc;
        if ($invoice->type !== 'customer' || ! static::active()) {
            return;
        }

        EinvoiceDocument::firstOrCreate(['subject_type' => $doc->getMorphClass(), 'subject_id' => $doc->id], ['uuid' => (string) Str::uuid(), 'issued_at' => now(), 'status' => 'pending', 'environment' => static::active()->environment]);
        dispatch(fn () => app(static::class)->process())->afterResponse();   // after the page is sent: the user never waits for ZATCA
    }

    /** Sends every pending document of the current company, oldest first. Stops at the first time ZATCA cannot be reached, to keep the order. */
    public function process(): void
    {
        $unit = static::active();
        $lock = $unit ? Cache::lock('einvoice-'.$unit->company_id, 300) : null;
        if (! $lock?->get()) {
            return;
        }

        try {
            foreach (EinvoiceDocument::where('status', 'pending')->where('environment', $unit->environment)->orderBy('created_at')->orderBy('id')->get() as $doc) {
                if (! $this->submit($doc, $unit)) {
                    break;
                }
            }
        } finally {
            $lock->release();
        }
    }

    /** Puts a blocked, stuck or rejected document back in the queue. A rejected one is rebuilt with a new number: ZATCA never accepted the old one. */
    public function retry(EinvoiceDocument $doc): void
    {
        abort_unless(in_array($doc->status, ['pending', 'blocked', 'rejected'], true), 422);
        $fresh = $doc->status === 'rejected' ? ['icv' => null, 'previous_hash' => null, 'invoice_hash' => null, 'xml' => null, 'qr' => null, 'uuid' => (string) Str::uuid(), 'attempts' => 0] : [];
        $doc->update(['status' => 'pending'] + $fresh);

        dispatch(fn () => app(static::class)->process())->afterResponse();
    }

    /** @return bool false when ZATCA could not be reached */
    private function submit(EinvoiceDocument $doc, EinvoiceUnit $unit): bool
    {
        try {
            if ($doc->icv === null) {
                $this->prepare($doc, $unit);
            }
        } catch (DomainException $e) {
            $doc->update(['status' => 'blocked', 'response' => ['messages' => [$e->getMessage()]]]);

            return true;
        }

        $standard = (bool) preg_match('/InvoiceTypeCode name="01/', $doc->xml);
        $body = ['invoiceHash' => $doc->invoice_hash, 'uuid' => $doc->uuid, 'invoice' => base64_encode($doc->xml)];
        $auth = [$unit->production_certificate, $unit->production_secret];
        $gateway = new Gateway($unit->environment);

        try {
            $r = $standard ? $gateway->call('POST', '/invoices/clearance/single', $body, ['Clearance-Status' => '1'], $auth) : $gateway->call('POST', '/invoices/reporting/single', $body, [], $auth);
            if ($r['status'] === 303) {   // clearance is switched off for this taxpayer: report instead
                $standard = false;
                $r = $gateway->call('POST', '/invoices/reporting/single', $body, [], $auth);
            }
        } catch (DomainException $e) {
            $doc->update(['attempts' => $doc->attempts + 1, 'response' => ['messages' => [$e->getMessage()]]]);

            return false;
        }

        $v = $r['body']['validationResults'] ?? [];
        $messages = Gateway::messages($v) ?: [Gateway::reason($r)];
        $doc->attempts++;
        $doc->submitted_at = now();

        if (in_array($r['status'], [200, 202, 208], true)) {
            $cleared = $standard && ! empty($r['body']['clearedInvoice']) ? base64_decode($r['body']['clearedInvoice']) : null;
            $doc->fill(['status' => $standard ? 'cleared' : 'reported', 'cleared_xml' => $cleared, 'response' => ['http' => $r['status'], 'messages' => $messages]])->save();

            return true;
        }
        if ($r['status'] === 400) {
            $doc->fill(['status' => 'rejected', 'response' => ['http' => 400, 'messages' => $messages]])->save();

            return true;
        }

        // 401, 406, 5xx and anything unexpected: not the document's fault, keep it pending and try again later.
        $doc->fill(['response' => ['http' => $r['status'], 'messages' => $messages]])->save();

        return false;
    }

    /** Gives the document its counter number and previous hash, builds and signs it. Under a row lock so numbers are never reused or skipped. */
    private function prepare(EinvoiceDocument $doc, EinvoiceUnit $unit): void
    {
        DB::transaction(function () use ($doc, $unit) {
            $unit = EinvoiceUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $icv = $unit->last_icv + 1;
            $pih = $unit->last_hash ?: Onboarding::FIRST_HASH;

            $xml = (new InvoiceXml)->build($doc->subject, $doc->uuid, $icv, $pih, $doc->issued_at);
            $cert = preg_replace('/\s+/', '', base64_decode($unit->production_certificate));
            $signed = (new InvoiceSigner)->sign($xml, $unit->private_key, $cert, now());

            $doc->update(['icv' => $icv, 'previous_hash' => $pih, 'invoice_hash' => $signed['hash'], 'xml' => $signed['xml'], 'qr' => $signed['qr']]);
            $unit->update(['last_icv' => $icv, 'last_hash' => $signed['hash']]);
        });
    }
}
