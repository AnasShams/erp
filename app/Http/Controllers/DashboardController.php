<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $lowStock = Product::withOnHand()
            ->where('is_active', true)
            ->where('reorder_level', '>', 0)
            ->get()
            ->filter(fn ($p) => (float) $p->on_hand <= (float) $p->reorder_level)
            ->values();

        return view('dashboard', [
            'productCount'  => Product::count(),
            'partnerCount'  => Partner::count(),
            'openSales'     => SalesOrder::whereIn('status', ['draft', 'confirmed', 'delivered'])->count(),
            'openPurchases' => PurchaseOrder::whereIn('status', ['draft', 'confirmed', 'received'])->count(),
            'receivable'    => (float) Invoice::where('type', 'customer')->where('status', 'posted')->sum(DB::raw('total - paid')),
            'payable'       => (float) Invoice::where('type', 'vendor')->where('status', 'posted')->sum(DB::raw('total - paid')),
            'lowStock'      => $lowStock,
            'recentSales'   => SalesOrder::with('partner')->latest('id')->limit(5)->get(),
            'recentPurchases' => PurchaseOrder::with('partner')->latest('id')->limit(5)->get(),
        ]);
    }
}
