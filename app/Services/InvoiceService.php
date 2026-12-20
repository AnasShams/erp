<?php

namespace App\Services;

use App\Services\Zatca\Einvoicing;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Support\Money;
use App\Support\Tenant;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Payments, for both customer invoices and vendor bills.
 *   customer pays us : Dr Cash/Bank   / Cr 1100 Accounts Receivable
 *   we pay a vendor  : Dr 2000 AP     / Cr Cash/Bank
 */
class InvoiceService
{
    public function __construct(private AccountingService $accounting)
    {
    }

    public function pay(Invoice $invoice, string|int|float $amount, string $method, ?string $reference = null, ?string $date = null): Payment
    {
        return DB::transaction(function () use ($invoice, $amount, $method, $reference, $date) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->status !== 'posted') {
                throw new DomainException("{$invoice->number} is already {$invoice->status}.");
            }

            $amount  = Money::round($amount);
            $balance = $invoice->balance;

            if (Money::cmp($amount, 0) <= 0 || Money::cmp($amount, $balance) > 0) {
                throw new DomainException("Payment must be between 0.01 and the open balance of {$balance}.");
            }

            $payment = Payment::create([
                'invoice_id'   => $invoice->id,
                'payment_date' => $date ?? now()->toDateString(),
                'amount'       => $amount,
                'method'       => $method,
                'reference'    => $reference,
            ]);

            $cash = $method === 'bank' ? Tenant::account('bank') : Tenant::account('cash');

            $lines = $invoice->type === 'customer'
                ? [['account' => $cash, 'debit' => $amount], ['account' => Tenant::account('receivable'), 'credit' => $amount]]
                : [['account' => Tenant::account('payable'), 'debit' => $amount], ['account' => $cash, 'credit' => $amount]];

            $this->accounting->post("Payment for {$invoice->number}", $lines, $payment, $payment->payment_date->toDateString());

            $invoice->paid = Money::add($invoice->paid, $amount);
            $invoice->settle();

            return $payment;
        });
    }

    /**
     * Credit note: reduces what is owed on a posted invoice or bill by a net amount plus its share of the document's VAT.
     * Money only: goods returned are not put back into stock by this (shortcut: do a stock adjustment as well).
     *   customer: Dr Sales + Dr VAT payable / Cr Receivable      vendor: Dr Payable / Cr Inventory + Cr VAT receivable
     */
    public function credit(Invoice $invoice, string|int|float $net, string $reason, ?string $date = null): CreditNote
    {
        return DB::transaction(function () use ($invoice, $net, $reason, $date) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->status !== 'posted') {
                throw new DomainException("{$invoice->number} is {$invoice->status}; only an open document can be credited.");
            }

            $net   = Money::round($net);
            // In proportion to the document's own VAT: right for single-rate and mixed documents alike (a full credit returns exactly its VAT).
            $tax   = Money::cmp($invoice->subtotal, 0) > 0 ? Money::round(bcdiv(bcmul($net, Money::s($invoice->tax), 12), Money::s($invoice->subtotal), 12)) : '0.00';
            $total = Money::add($net, $tax);

            if (Money::cmp($net, 0) <= 0 || Money::cmp($total, $invoice->balance) > 0) {
                throw new DomainException("A credit note must be above 0.00 and, with VAT, not more than the open balance of {$invoice->balance}.");
            }

            $note = CreditNote::create([
                'number' => Numbering::next('CN'), 'invoice_id' => $invoice->id, 'credit_date' => $date ?? now()->toDateString(),
                'subtotal' => $net, 'tax' => $tax, 'total' => $total, 'reason' => $reason,
            ]);

            $lines = $invoice->type === 'customer'
                ? [['account' => Tenant::account('sales'), 'debit' => $net], ['account' => Tenant::account('vat_output'), 'debit' => $tax], ['account' => Tenant::account('receivable'), 'credit' => $total]]
                : [['account' => Tenant::account('payable'), 'debit' => $total], ['account' => Tenant::account('inventory'), 'credit' => $net], ['account' => Tenant::account('vat_input'), 'credit' => $tax]];

            $this->accounting->post("Credit note {$note->number} for {$invoice->number}: {$reason}", $lines, $note, $note->credit_date->toDateString());

            $invoice->credited = Money::add($invoice->credited, $total);
            $invoice->settle();
            Einvoicing::queue($note);

            return $note;
        });
    }

    /**
     * Void an invoice or vendor bill (the credit note case). Allowed only while nothing has been paid.
     * The receivable/payable entry is reversed and the order goes back one step.
     */
    public function void(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (Money::cmp($invoice->paid, 0) > 0) {
                throw new DomainException('Reverse the payments on this document first.');
            }
            if (Money::cmp($invoice->credited, 0) > 0) {
                throw new DomainException('This document has credit notes and cannot be voided.');
            }
            if ($invoice->status !== 'posted') {
                throw new DomainException("{$invoice->number} is {$invoice->status} and cannot be voided.");
            }
            $e = $invoice->einvoice;
            if ($e && ($e->icv !== null && $e->status !== 'rejected')) {
                throw new DomainException('This invoice has been signed for ZATCA and cannot be voided. Issue a credit note instead.');
            }
            $e?->delete();   // never sent (blocked, waiting or rejected): nothing to keep

            foreach ($this->accounting->activeEntriesFor($invoice) as $entry) {
                $this->accounting->reverse($entry, "Void {$invoice->number}");
            }

            $invoice->update(['status' => 'cancelled']);

            if ($invoice->sales_order_id) {
                SalesOrder::find($invoice->sales_order_id)?->update(['status' => 'delivered']);
            }
            if ($invoice->purchase_order_id) {
                PurchaseOrder::find($invoice->purchase_order_id)?->update(['status' => 'received']);
            }
        });
    }

    /** Undo a payment (wrong amount, wrong invoice, bounced cheque). The invoice reopens. */
    public function reversePayment(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->reversed_at) {
                throw new DomainException('This payment has already been reversed.');
            }

            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();

            foreach ($this->accounting->activeEntriesFor($payment) as $entry) {
                $this->accounting->reverse($entry, "Reversal of payment on {$invoice->number}");
            }

            $payment->update(['reversed_at' => now()]);
            $invoice->paid = max('0.00', Money::sub($invoice->paid, $payment->amount));
            $invoice->settle();
        });
    }
}
