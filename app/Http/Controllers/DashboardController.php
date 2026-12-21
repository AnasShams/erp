<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $lowStock = Product::withOnHand()
            ->where('is_active', true)
            ->where('reorder_level', '>', 0)
            ->get()
            ->filter(fn ($p) => (float) $p->on_hand <= (float) $p->reorder_level)
            ->values();

        $open = \App\Models\EinvoiceDocument::whereNotIn('status', ['cleared', 'reported']);
        $einvoiceOpen = (clone $open)->count();
        $einvoiceLate = (clone $open)->where('issued_at', '<', now()->subHours(20))->count();   // ZATCA allows 24 hours to report a simplified invoice

        return view('dashboard', [
            'einvoiceOpen' => $einvoiceOpen, 'einvoiceLate' => $einvoiceLate,
            'productCount'  => Product::count(),
            'partnerCount'  => Partner::count(),
            'openSales'     => SalesOrder::whereIn('status', ['draft', 'confirmed', 'delivered'])->count(),
            'openPurchases' => PurchaseOrder::whereIn('status', ['draft', 'confirmed', 'received'])->count(),
            'receivable'    => (float) Invoice::where('type', 'customer')->where('status', 'posted')->sum(DB::raw('total - paid - credited')),
            'payable'       => (float) Invoice::where('type', 'vendor')->where('status', 'posted')->sum(DB::raw('total - paid - credited')),
            'chart'         => $this->monthly($months = in_array((int) $request->query('months'), [3, 6, 12], true) ? (int) $request->query('months') : 6),
            'months'        => $months,
            'lowStock'      => $lowStock,
            'recentSales'   => SalesOrder::with('partner')->latest('id')->limit(5)->get(),
            'recentPurchases' => PurchaseOrder::with('partner')->latest('id')->limit(5)->get(),
        ]);
    }

    /** Invoiced and billed amounts before VAT for the last 3, 6 or 12 months, for the kinds this person may see. */
    private function monthly(int $count): array
    {
        $start = now()->startOfMonth()->subMonths($count - 1);
        $months = collect(range(0, $count - 1))->map(fn ($i) => $start->copy()->addMonths($i));
        $docs = Invoice::whereDate('invoice_date', '>=', $start)->whereIn('status', ['posted', 'paid'])->get(['type', 'invoice_date', 'subtotal']); // shortcut: credit notes are not netted off, switch to a journal query if that matters

        $series = [];
        foreach (['customer' => ['Sales', '#1e3a8a', 'invoice.view_customer'], 'vendor' => ['Purchases', '#a16207', 'invoice.view_vendor']] as $type => [$name, $color, $permission]) {
            $name = __($name);
            if (auth()->user()->can($permission)) {
                $series[] = ['name' => $name, 'color' => $color, 'values' => $months->map(fn ($m) => (float) $docs->where('type', $type)->filter(fn ($d) => $d->invoice_date->isSameMonth($m))->sum('subtotal'))->all()];
            }
        }

        return ['labels' => $months->map(fn ($m) => $count > 6 ? $m->translatedFormat('M y') : $m->translatedFormat('M'))->all(), 'series' => $series];
    }
}
