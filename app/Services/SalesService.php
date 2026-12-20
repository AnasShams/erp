<?php

namespace App\Services;

use App\Services\Zatca\Einvoicing;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Support\Money;
use App\Support\Tenant;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Sales workflow:  draft -> confirmed -> delivered -> invoiced
 *   deliver : stock out + book cost of goods sold   (Dr 5000 COGS / Cr 1200 Inventory)
 *   invoice : book the receivable                    (Dr 1100 AR   / Cr 4000 Revenue)
 */
class SalesService
{
    public function __construct(private StockService $stock, private AccountingService $accounting)
    {
    }

    public function confirm(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['draft'], 'confirmed');
            if (! $order->lines()->exists()) {
                throw new DomainException('Add at least one line before confirming.');
            }
            $order->update(['status' => 'confirmed']);
        });
    }

    public function deliver(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['confirmed'], 'delivered');
            $cogs = '0.00';

            foreach ($order->lines()->with('product')->get() as $line) {
                $cost = Money::s($line->product->cost_price);
                $this->stock->move(
                    $line->product,
                    $order->warehouse_id,
                    -(float) $line->quantity,
                    'delivery',
                    $order,
                    $cost,
                    "Delivery {$order->number}"
                );
                $line->update(['unit_cost' => $cost]);
                $cogs = Money::add($cogs, Money::mul($line->quantity, $cost));
            }

            if (Money::cmp($cogs, 0) > 0) {
                $this->accounting->post("Cost of goods sold {$order->number}", [
                    ['account' => Tenant::account('cogs'), 'debit' => $cogs],
                    ['account' => Tenant::account('inventory'), 'credit' => $cogs],
                ], $order);
            }

            $order->update(['status' => 'delivered']);
        });
    }

    /**
     * Undo a delivery: goods go back into stock at the cost they left at,
     * and the cost of goods sold entry is reversed. Order returns to "confirmed".
     * An invoiced order must have its invoice voided first.
     */
    public function returnDelivery(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['delivered'], 'confirmed');

            foreach ($order->lines()->with('product')->get() as $line) {
                $this->stock->move(
                    $line->product,
                    $order->warehouse_id,
                    (float) $line->quantity,
                    'delivery_return',
                    $order,
                    Money::s($line->unit_cost),
                    "Delivery reversed {$order->number}"
                );
                $line->update(['unit_cost' => 0]);
            }

            foreach ($this->accounting->activeEntriesFor($order) as $entry) {
                $this->accounting->reverse($entry, "Reversal of delivery {$order->number}");
            }

            $order->update(['status' => 'confirmed']);
        });
    }

    public function invoice(SalesOrder $order): Invoice
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['delivered'], 'invoiced');

            $split = Tenant::vatSplit($order->total, $order->lines()->with('product')->get());

            $invoice = Invoice::create([
                'number'         => Numbering::next('INV'),
                'type'           => 'customer',
                'partner_id'     => $order->partner_id,
                'sales_order_id' => $order->id,
                'invoice_date'   => now()->toDateString(),
                'due_date'       => now()->addDays(30)->toDateString(),
                'subtotal'       => $order->total,
                'tax_rate'       => Tenant::vatRate(),
                'tax'            => $tax = $split['tax'],
                'zero_rated_net' => $split['zero'],
                'exempt_net'     => $split['exempt'],
                'total'          => $gross = Money::add($order->total, $tax),
                'paid'           => 0,
                'status'         => 'posted',
            ]);

            $this->accounting->post("Invoice {$invoice->number} ({$order->number})", [
                ['account' => Tenant::account('receivable'), 'debit' => $gross],
                ['account' => Tenant::account('sales'), 'credit' => $order->total],
                ['account' => Tenant::account('vat_output'), 'credit' => $tax],
            ], $invoice);

            $order->update(['status' => 'invoiced']);
            Einvoicing::queue($invoice);

            return $invoice;
        });
    }

    public function cancel(SalesOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['draft', 'confirmed'], 'cancelled');
            $order->update(['status' => 'cancelled']);
        });
    }

    /** Re-read the order with a row lock and make sure it is in an allowed status. */
    private function lock(SalesOrder $order, array $allowed, string $target): SalesOrder
    {
        $fresh = SalesOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (! in_array($fresh->status, $allowed, true)) {
            throw new DomainException("Order {$fresh->number} is {$fresh->status}; it cannot move to {$target}.");
        }

        return $fresh;
    }
}
