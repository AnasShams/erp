<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMove;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Inventory is a ledger: every change is a row in stock_moves.
 * On-hand quantity is always the SUM of the moves, never a column that can drift.
 */
class StockService
{
    public function onHand(string $productId, ?string $warehouseId = null): float
    {
        return (float) StockMove::where('product_id', $productId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->sum('quantity');
    }

    /**
     * Record a stock movement. Positive quantity = in, negative = out.
     * Refuses to take a warehouse below zero.
     */
    public function move(
        Product $product,
        string $warehouseId,
        float $quantity,
        string $type,
        ?Model $reference = null,
        string|float|null $unitCost = null,
        ?string $note = null,
    ): StockMove {
        return DB::transaction(function () use ($product, $warehouseId, $quantity, $type, $reference, $unitCost, $note) {
            // Lock the product row so two simultaneous deliveries cannot both pass the check.
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($quantity < 0) {
                $available = $this->onHand($locked->id, $warehouseId);
                if ($available + $quantity < -0.0005) {
                    throw new DomainException(sprintf(
                        'Not enough stock for %s: need %s, only %s available in this warehouse.',
                        $locked->sku,
                        rtrim(rtrim(number_format(abs($quantity), 3, '.', ''), '0'), '.'),
                        rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.') ?: '0'
                    ));
                }
            }

            return StockMove::create([
                'product_id'     => $locked->id,
                'warehouse_id'   => $warehouseId,
                'quantity'       => $quantity,
                'unit_cost'      => $unitCost ?? $locked->cost_price,
                'type'           => $type,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id'   => $reference?->getKey(),
                'note'           => $note,
                'user_id'        => auth()->id(),
            ]);
        });
    }
}
