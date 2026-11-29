<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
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
                $qty     = (float) $line->quantity;
                $cost    = (float) $line->unit_cost;

                // Weighted average cost: (old value + new value) / total quantity.
                $onHand  = $this->stock->onHand($product->id);
                $newCost = $onHand > 0
                    ? (($onHand * (float) $product->cost_price) + ($qty * $cost)) / ($onHand + $qty)
                    : $cost;

                $this->stock->move($product, $order->warehouse_id, $qty, 'receipt', $order, $cost, "Receipt {$order->number}");
                $product->update(['cost_price' => round($newCost, 2)]);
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
                $qty     = (float) $line->quantity;
                $cost    = (float) $line->unit_cost;
                $onHand  = $this->stock->onHand($product->id);

                // Throws "Not enough stock" if the goods are no longer here.
                $this->stock->move($product, $order->warehouse_id, -$qty, 'receipt_return', $order, $cost, "Receipt reversed {$order->number}");

                $remaining = $onHand - $qty;
                if ($remaining > 0) {
                    $oldCost = (($onHand * (float) $product->cost_price) - ($qty * $cost)) / $remaining;
                    $product->update(['cost_price' => round(max($oldCost, 0), 2)]);
                }
            }

            $order->update(['status' => 'confirmed']);
        });
    }

    public function bill(PurchaseOrder $order): Invoice
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order, ['received'], 'billed');

            $bill = Invoice::create([
                'number'            => Numbering::next('BILL'),
                'type'              => 'vendor',
                'partner_id'        => $order->partner_id,
                'purchase_order_id' => $order->id,
                'invoice_date'      => now()->toDateString(),
                'due_date'          => now()->addDays(30)->toDateString(),
                'total'             => $order->total,
                'paid'              => 0,
                'status'            => 'posted',
            ]);

            $this->accounting->post("Vendor bill {$bill->number} ({$order->number})", [
                ['account' => config('erp.accounts.inventory'), 'debit' => (float) $order->total],
                ['account' => config('erp.accounts.payable'), 'credit' => (float) $order->total],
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
