<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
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

    public function pay(Invoice $invoice, float $amount, string $method, ?string $reference = null, ?string $date = null): Payment
    {
        return DB::transaction(function () use ($invoice, $amount, $method, $reference, $date) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($invoice->status !== 'posted') {
                throw new DomainException("{$invoice->number} is already {$invoice->status}.");
            }

            $amount  = round($amount, 2);
            $balance = round((float) $invoice->total - (float) $invoice->paid, 2);

            if ($amount <= 0 || $amount > $balance + 0.004) {
                throw new DomainException("Payment must be between 0.01 and the open balance of {$balance}.");
            }

            $payment = Payment::create([
                'invoice_id'   => $invoice->id,
                'payment_date' => $date ?? now()->toDateString(),
                'amount'       => $amount,
                'method'       => $method,
                'reference'    => $reference,
            ]);

            $cash = $method === 'bank' ? config('erp.accounts.bank') : config('erp.accounts.cash');

            $lines = $invoice->type === 'customer'
                ? [['account' => $cash, 'debit' => $amount], ['account' => config('erp.accounts.receivable'), 'credit' => $amount]]
                : [['account' => config('erp.accounts.payable'), 'debit' => $amount], ['account' => $cash, 'credit' => $amount]];

            $this->accounting->post("Payment for {$invoice->number}", $lines, $payment, $payment->payment_date->toDateString());

            $paid = round((float) $invoice->paid + $amount, 2);
            $invoice->update([
                'paid'   => $paid,
                'status' => $paid >= (float) $invoice->total - 0.004 ? 'paid' : 'posted',
            ]);

            return $payment;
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

            if ((float) $invoice->paid > 0.004) {
                throw new DomainException('Reverse the payments on this document first.');
            }
            if ($invoice->status !== 'posted') {
                throw new DomainException("{$invoice->number} is {$invoice->status} and cannot be voided.");
            }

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
            $invoice->update([
                'paid'   => max(0, round((float) $invoice->paid - (float) $payment->amount, 2)),
                'status' => 'posted',
            ]);
        });
    }
}
