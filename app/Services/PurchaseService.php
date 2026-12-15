<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Support\Money;
use App\Support\Tenant;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Purchasing workflow:  draft -> confirmed -> received -> billed
 *   receive : stock in, product cost becomes the weighted average
 *   bill    : book the payable   (Dr 1200 Inventory / Cr 2000 Accounts Payable)
 */
class PurchaseService
{
    public function __construct(private StockService $stock, private AccountingService $accounting)
    {
    }

    public function confirm(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['draft'], 'confirmed');
            if (! $order->lines()->exists()) {
                throw new DomainException('Add at least one line before confirming.');
            }
            $order->update(['status' => 'confirmed']);
        });
    }

    public function receive(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['confirmed'], 'received');

            foreach ($order->lines()->get() as $line) {
                $product = Product::whereKey($line->product_id)->lockForUpdate()->firstOrFail();
                $qty     = Money::s($line->quantity);
                $cost    = Money::s($line->unit_cost);

                // Weighted average cost: (old value + new value) / total quantity, kept to 4 places.
                $onHand  = Money::s($this->stock->onHand($product->id));
                $newCost = bccomp($onHand, '0', 3) > 0
                    ? Money::div(bcadd(bcmul($onHand, $product->cost_price, 8), bcmul($qty, $cost, 8), 8), bcadd($onHand, $qty, 3))
                    : Money::round($cost, 4);

                $this->stock->move($product, $order->warehouse_id, (float) $qty, 'receipt', $order, $cost, "Receipt {$order->number}");
                $product->update(['cost_price' => $newCost]);
            }

            $order->update(['status' => 'received']);
        });
    }

    /**
     * Undo a goods receipt: stock goes back out and the average cost is recalculated
     * without those goods. Refused if some of the goods were already sold.
     * A billed order must have its bill voided first.
     */
    public function reverseReceipt(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['received'], 'confirmed');

            foreach ($order->lines()->get() as $line) {
                $product = Product::whereKey($line->product_id)->lockForUpdate()->firstOrFail();
                $qty     = Money::s($line->quantity);
                $cost    = Money::s($line->unit_cost);
                $onHand  = Money::s($this->stock->onHand($product->id));

                // Throws "Not enough stock" if the goods are no longer here.
                $this->stock->move($product, $order->warehouse_id, -(float) $qty, 'receipt_return', $order, $cost, "Receipt reversed {$order->number}");

                $remaining = bcsub($onHand, $qty, 3);
                if (bccomp($remaining, '0', 3) > 0) {
                    $oldCost = Money::div(bcsub(bcmul($onHand, $product->cost_price, 8), bcmul($qty, $cost, 8), 8), $remaining);
                    $product->update(['cost_price' => max('0', $oldCost)]);
                }
            }

            $order->update(['status' => 'confirmed']);
        });
    }

    public function bill(PurchaseOrder $order): Invoice
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['received'], 'billed');

            $split = Tenant::vatSplit($order->total, $order->lines()->with('product')->get());

            $bill = Invoice::create([
                'number'            => Numbering::next('BILL'),
                'type'              => 'vendor',
                'partner_id'        => $order->partner_id,
                'purchase_order_id' => $order->id,
                'invoice_date'      => now()->toDateString(),
                'due_date'          => now()->addDays(30)->toDateString(),
                'subtotal'          => $order->total,
                'tax_rate'          => Tenant::vatRate(),
                'tax'               => $tax = $split['tax'],
                'zero_rated_net'    => $split['zero'],
                'exempt_net'        => $split['exempt'],
                'total'             => $gross = Money::add($order->total, $tax),
                'paid'              => 0,
                'status'            => 'posted',
            ]);

            $this->accounting->post("Vendor bill {$bill->number} ({$order->number})", [
                ['account' => Tenant::account('inventory'), 'debit' => $order->total],
                ['account' => Tenant::account('vat_input'), 'debit' => $tax],
                ['account' => Tenant::account('payable'), 'credit' => $gross],
            ], $bill);

            $order->update(['status' => 'billed']);

            return $bill;
        });
    }

    public function cancel(PurchaseOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['draft', 'confirmed'], 'cancelled');
            $order->update(['status' => 'cancelled']);
        });
    }

    private function lock(PurchaseOrder $order, array $allowed, string $target): PurchaseOrder
    {
        $fresh = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

        if (! in_array($fresh->status, $allowed, true)) {
            throw new DomainException("Order {$fresh->number} is {$fresh->status}; it cannot move to {$target}.");
        }

        return $fresh;
    }
}
