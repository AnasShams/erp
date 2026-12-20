<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesActions;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoiceService;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    use HandlesActions;

    public function index(Request $request)
    {
        $invoices = Invoice::with('partner')
            ->whereIn('type', $this->visibleTypes())
            ->when($request->type, fn ($q, $t) => $q->where('type', $t))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('invoices.index', compact('invoices'));
    }

    public function show(Invoice $invoice)
    {
        abort_unless(in_array($invoice->type, $this->visibleTypes(), true), 403);

        $invoice->load(['partner', 'payments', 'salesOrder', 'purchaseOrder', 'creditNotes', 'einvoice']);

        return view('invoices.show', compact('invoice'));
    }

    /** Sales sees customer invoices, purchasing sees vendor bills, accountant and admin see both. */
    private function visibleTypes(): array
    {
        $user = auth()->user();
        $types = [];
        if ($user->can('invoice.view_customer')) {
            $types[] = 'customer';
        }
        if ($user->can('invoice.view_vendor')) {
            $types[] = 'vendor';
        }
        abort_if($types === [], 403);

        return $types;
    }

    public function void(Invoice $invoice, InvoiceService $service)
    {
        return $this->run(fn () => $service->void($invoice), "{$invoice->number} voided and its accounting entry reversed.");
    }

    public function reversePayment(Payment $payment, InvoiceService $service)
    {
        return $this->run(fn () => $service->reversePayment($payment), 'Payment reversed and the balance reopened.');
    }

    /** A clean page to print or save as PDF from the browser. */
    public function print(Invoice $invoice)
    {
        abort_unless(in_array($invoice->type, $this->visibleTypes(), true), 403);
        $invoice->load(['partner', 'creditNotes']);
        $lines = $invoice->sales_order_id ? \App\Models\SalesOrderLine::where('sales_order_id', $invoice->sales_order_id)->with('product')->get()->map(fn ($l) => [$l->product->name, $l->quantity, $l->unit_price, $l->line_total])
            : \App\Models\PurchaseOrderLine::where('purchase_order_id', $invoice->purchase_order_id)->with('product')->get()->map(fn ($l) => [$l->product->name, $l->quantity, $l->unit_cost, $l->line_total]);

        $company = \App\Models\Company::findOrFail(\App\Support\Tenant::id());
        $vatNo = $company->settings['vat']['number'] ?? null;
        $qr = $invoice->type === 'customer' && $vatNo
            ? \App\Support\ZatcaQr::svg(\App\Support\ZatcaQr::payload($company->name, $vatNo, $invoice->created_at->utc()->format('Y-m-d\\TH:i:s\\Z'), (string) $invoice->total, (string) $invoice->tax))
            : null;

        $notice = null;
        if ($e = $invoice->einvoice) {
            // The ZATCA code replaces the old five-field one. For a cleared invoice it is the one ZATCA stamped.
            $source = $e->cleared_xml ?: $e->xml;
            $qr = $source && preg_match('#<cbc:ID>QR</cbc:ID>.*?<cbc:EmbeddedDocumentBinaryObject[^>]*>(.*?)</#s', $source, $m) ? \App\Support\ZatcaQr::svg(trim($m[1])) : null;
            $standard = $e->xml && preg_match('/InvoiceTypeCode name="01/', $e->xml);
            if (! in_array($e->status, ['cleared', 'reported'], true)) {
                $notice = $standard || in_array($e->status, ['blocked', 'rejected'], true)
                    ? 'Not accepted by ZATCA yet. This is not a valid tax invoice until it is: do not give it to the customer.' : null;
                $qr = $standard ? null : $qr;
            }
        }

        return view('invoices.print', ['invoice' => $invoice, 'lines' => $lines, 'company' => $company, 'qr' => $qr, 'notice' => $notice]);
    }

    public function credit(Request $request, Invoice $invoice, InvoiceService $service)
    {
        abort_unless(in_array($invoice->type, $this->visibleTypes(), true), 403);
        $data = $request->validate(['amount' => 'required|numeric|gt:0', 'reason' => 'required|string|max:200', 'credit_date' => 'required|date']);

        return $this->run(fn () => $service->credit($invoice, $data['amount'], $data['reason'], $data['credit_date']), 'Credit note posted and the balance reduced.');
    }

    public function pay(Request $request, Invoice $invoice, InvoiceService $service)
    {
        $data = $request->validate([
            'amount'       => 'required|numeric|gt:0',
            'method'       => 'required|in:cash,bank',
            'payment_date' => 'required|date',
            'reference'    => 'nullable|string|max:100',
        ]);

        return $this->run(
            fn () => $service->pay($invoice, $data['amount'], $data['method'], $data['reference'] ?? null, $data['payment_date']),
            'Payment recorded and posted to accounting.'
        );
    }
}
