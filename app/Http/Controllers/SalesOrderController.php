<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesActions;
use App\Models\Partner;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\Numbering;
use App\Services\SalesService;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesOrderController extends Controller
{
    use HandlesActions;

    public function __construct(private SalesService $service)
    {
    }

    public function index(Request $request)
    {
        $orders = SalesOrder::with('partner')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('sales.index', compact('orders'));
    }

    public function create()
    {
        return view('sales.create', [
            'partners'   => Partner::customers()->get(),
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
            'lines.*.unit_price'  => 'required|numeric|min:0',
        ]);

        $order = DB::transaction(function () use ($data) {
            $order = SalesOrder::create([
                'number'       => Numbering::next('SO'),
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
                $lineTotal = Money::mul($line['quantity'], $line['unit_price']);
                $order->lines()->create([
                    'product_id' => $line['product_id'],
                    'quantity'   => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => $lineTotal,
                ]);
                $total = Money::add($total, $lineTotal);
            }
            $order->update(['total' => $total]);

            return $order;
        });

        return redirect()->route('sales.show', $order)->with('success', __('Order :number created as draft.', ['number' => $order->number]));
    }

    public function show(SalesOrder $order)
    {
        $order->load(['partner', 'warehouse', 'lines.product', 'invoice']);

        return view('sales.show', compact('order'));
    }

    public function destroy(SalesOrder $order)
    {
        if ($order->status !== 'draft') {
            return back()->with('error', 'Only draft orders can be deleted. Cancel the order instead.');
        }
        $order->delete();

        return redirect()->route('sales.index')->with('success', 'Draft order deleted.');
    }

    public function confirm(SalesOrder $order)
    {
        return $this->run(fn () => $this->service->confirm($order), 'Order confirmed.');
    }

    public function deliver(SalesOrder $order)
    {
        return $this->run(fn () => $this->service->deliver($order), 'Goods delivered, stock reduced and cost of goods sold booked.');
    }

    public function invoice(SalesOrder $order)
    {
        return $this->run(fn () => $this->service->invoice($order), 'Invoice created and posted to accounting.');
    }

    public function returnDelivery(SalesOrder $order)
    {
        return $this->run(fn () => $this->service->returnDelivery($order), 'Delivery reversed: goods are back in stock and the cost entry is cancelled.');
    }

    public function cancel(SalesOrder $order)
    {
        return $this->run(fn () => $this->service->cancel($order), 'Order cancelled.');
    }
}
