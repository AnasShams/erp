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
    /** The invoice as a downloadable PDF, built on the server so it does not depend on the browser's own print step (Safari on Mac saved it blank). */
    public function pdf(Invoice $invoice)
    {
        $html = $this->print($invoice, true)->render();
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $mpdf = new \Mpdf\Mpdf(['tempDir' => $dir, 'mode' => 'utf-8', 'format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 12, 'default_font' => 'dejavusans']);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '-', $invoice->number).'.pdf"']);
    }

    public function print(Invoice $invoice, bool $pdf = false)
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

        $us = $this->party($company->name, $vatNo, $company->settings['seller'] ?? [], ['CR no.' => $company->settings['seller']['crn'] ?? null]);
        $them = $this->party($invoice->partner->name, $invoice->partner->vat_number, $invoice->partner->only(['street', 'building_number', 'district', 'city', 'postal_code', 'additional_number', 'country']) + ['free' => $invoice->partner->address],
            [$invoice->partner->id_scheme ? $invoice->partner->id_scheme.' no.' : 'ID no.' => $invoice->partner->vat_number ? null : $invoice->partner->id_number, 'Phone' => $invoice->partner->phone, 'Email' => $invoice->partner->email]);
        [$seller, $buyer] = $invoice->type === 'customer' ? [$us, $them] : [$them, $us];

        return view('invoices.print', ['invoice' => $invoice, 'lines' => $lines, 'company' => $company, 'qr' => $qr, 'notice' => $notice, 'seller' => $seller, 'buyer' => $buyer, 'pdf' => $pdf,
            'bank' => $invoice->type === 'customer' ? array_filter($company->settings['bank'] ?? [], fn ($v) => filled($v)) : []]);
    }

    /** One side of the invoice as the printed page shows it: name, address lines, VAT number and other identifiers. Empty parts are left out. */
    private function party(string $name, ?string $vat, array $a, array $ids): array
    {
        $line = fn (...$parts) => trim(implode(' ', array_filter($parts, fn ($p) => filled($p))));

        return [
            'name' => $name, 'vat' => $vat,
            'address' => array_values(array_filter([
                $line($a['building_number'] ?? null, $a['street'] ?? null), $a['district'] ?? null, $line($a['city'] ?? null, $a['postal_code'] ?? null),
                filled($a['additional_number'] ?? null) ? 'Additional no. '.$a['additional_number'] : null, $a['free'] ?? null,
                ($a['country'] ?? null) && $a['country'] !== 'SA' ? $a['country'] : 'Saudi Arabia',
            ], fn ($l) => filled($l))),
            'ids' => array_filter($ids, fn ($v) => filled($v)),
        ];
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
