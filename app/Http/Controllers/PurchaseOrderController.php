<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesActions;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Warehouse;
use App\Services\Numbering;
use App\Services\PurchaseService;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    use HandlesActions;

    public function __construct(private PurchaseService $service)
    {
    }

    public function index(Request $request)
    {
        $orders = PurchaseOrder::with('partner')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchases.index', compact('orders'));
    }

    public function create()
    {
        return view('purchases.create', [
            'partners'   => Partner::suppliers()->get(),
            'products'   => Product::where('is_active', true)->orderBy('name')->get(),
            'warehouses' => Warehouse::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'partner_id'          => ['required', Tenant::exists('partners')],
            'warehouse_id'        => ['required', Tenant::exists('warehouses')],
            'order_date'          => 'required|date',
            'notes'               => 'nullable|string|max:1000',
            'lines'               => 'required|array|min:1',
            'lines.*.product_id'  => ['required', Tenant::exists('products')],
            'lines.*.quantity'    => 'required|numeric|gt:0',
            'lines.*.unit_cost'   => 'required|numeric|min:0',
        ]);

        $order = DB::transaction(function () use ($data) {
            $order = PurchaseOrder::create([
                'number'       => Numbering::next('PO'),
                'partner_id'   => $data['partner_id'],
                'warehouse_id' => $data['warehouse_id'],
                'order_date'   => $data['order_date'],
                'notes'        => $data['notes'] ?? null,
                'status'       => 'draft',
                'total'        => 0,
                'user_id'      => auth()->id(),
            ]);

            $total = '0.00';
            foreach ($data['lines'] as $line) {
                $lineTotal = Money::mul($line['quantity'], $line['unit_cost']);
                $order->lines()->create([
                    'product_id' => $line['product_id'],
                    'quantity'   => $line['quantity'],
                    'unit_cost'  => $line['unit_cost'],
                    'line_total' => $lineTotal,
                ]);
                $total = Money::add($total, $lineTotal);
            }
            $order->update(['total' => $total]);

            return $order;
        });

        return redirect()->route('purchases.show', $order)->with('success', __('Order :number created as draft.', ['number' => $order->number]));
    }

    public function show(PurchaseOrder $order)
    {
        $order->load(['partner', 'warehouse', 'lines.product', 'invoice']);

        return view('purchases.show', compact('order'));
    }

    public function destroy(PurchaseOrder $order)
    {
        if ($order->status !== 'draft') {
            return back()->with('error', 'Only draft orders can be deleted. Cancel the order instead.');
        }
        $order->delete();

        return redirect()->route('purchases.index')->with('success', 'Draft order deleted.');
    }

    public function confirm(PurchaseOrder $order)
    {
        return $this->run(fn () => $this->service->confirm($order), 'Order confirmed.');
    }

    public function receive(PurchaseOrder $order)
    {
        return $this->run(fn () => $this->service->receive($order), 'Goods received, stock increased and average cost updated.');
    }

    public function bill(PurchaseOrder $order)
    {
        return $this->run(fn () => $this->service->bill($order), 'Vendor bill created and posted to accounting.');
    }

    public function reverseReceipt(PurchaseOrder $order)
    {
        return $this->run(fn () => $this->service->reverseReceipt($order), 'Receipt reversed: goods removed from stock and average cost restored.');
    }

    public function cancel(PurchaseOrder $order)
    {
        return $this->run(fn () => $this->service->cancel($order), 'Order cancelled.');
    }
}
