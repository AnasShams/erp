<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesActions;
use App\Models\Product;
use App\Models\StockMove;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\StockService;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    use HandlesActions;

    public function index(Request $request)
    {
        $moves = StockMove::with(['product', 'warehouse', 'user'])
            ->when($request->product_id, fn ($q, $id) => $q->where('product_id', $id))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('stock.index', [
            'moves'    => $moves,
            'products' => Product::orderBy('name')->get(),
        ]);
    }

    public function adjust()
    {
        return view('stock.adjust', [
            'products'   => Product::withOnHand()->where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::orderBy('name')->get(),
        ]);
    }

    /**
     * Manual stock correction (count differences, opening stock, damage).
     * Increase: Dr 1200 Inventory / Cr 5100 Inventory Adjustments
     * Decrease: Dr 5100 Inventory Adjustments / Cr 1200 Inventory
     */
    public function storeAdjustment(Request $request, StockService $stock, AccountingService $accounting)
    {
        $data = $request->validate([
            'product_id'   => ['required', Tenant::exists('products')],
            'warehouse_id' => ['required', Tenant::exists('warehouses')],
            'quantity'     => 'required|numeric|not_in:0',
            'note'         => 'required|string|max:255',
        ]);

        return $this->run(function () use ($data, $stock, $accounting) {
            DB::transaction(function () use ($data, $stock, $accounting) {
                $product = Product::findOrFail($data['product_id']);
                $qty     = (float) $data['quantity'];
                $cost    = Money::s($product->cost_price);

                $move  = $stock->move($product, $data['warehouse_id'], $qty, 'adjustment', null, $cost, $data['note']);
                $value = Money::mul(abs($qty), $cost);

                if (Money::cmp($value, 0) > 0) {
                    $accounting->post("Stock adjustment: {$product->sku} ({$data['note']})", $qty > 0
                        ? [['account' => Tenant::account('inventory'), 'debit' => $value], ['account' => Tenant::account('inventory_adj'), 'credit' => $value]]
                        : [['account' => Tenant::account('inventory_adj'), 'debit' => $value], ['account' => Tenant::account('inventory'), 'credit' => $value]],
                        $move);
                }
            });
        }, 'Stock adjusted.');
    }
}
