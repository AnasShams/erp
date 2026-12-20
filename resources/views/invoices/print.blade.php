<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $invoice->number }}</title>
<style>
body{font:14px/1.5 'IBM Plex Sans',system-ui,sans-serif;color:#0f172a;max-width:780px;margin:24px auto;padding:0 16px}
table{width:100%;border-collapse:collapse;margin:16px 0}th,td{padding:6px 8px;border-bottom:1px solid #ddd;text-align:left}.num{text-align:right}
.top{display:flex;justify-content:space-between}h1{margin:0 0 4px}.tot td{border:0;padding:2px 8px}@media print{.no-print{display:none}}
</style></head><body>
<p class="no-print"><button onclick="window.print()">Print / save as PDF</button> <a href="{{ route('invoices.show', $invoice) }}">Back</a></p>
@if (! empty($notice))<p style="border:2px solid #b45309;padding:8px;color:#b45309"><strong>{{ $notice }}</strong></p>@endif
<div class="top">
    <div><h1>{{ $invoice->type === 'customer' ? ((float) $invoice->tax > 0 ? 'Tax invoice' : 'Invoice') : 'Vendor bill' }} {{ $invoice->number }}</h1>
        Date {{ $invoice->invoice_date->format('Y-m-d') }}@if ($invoice->due_date), due {{ $invoice->due_date->format('Y-m-d') }}@endif</div>
    <div class="num"><strong>{{ $company->name }}</strong>@if (! empty($company->settings['vat']['number']))<br>VAT no. {{ $company->settings['vat']['number'] }}@endif</div>
</div>
<p><strong>{{ $invoice->type === 'customer' ? 'Bill to' : 'From' }}:</strong> {{ $invoice->partner->name }}</p>
<table>
    <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Amount</th></tr></thead>
    <tbody>@foreach ($lines as [$name, $qty, $price, $amount])<tr><td>{{ $name }}</td><td class="num">{{ rtrim(rtrim($qty, '0'), '.') }}</td><td class="num">{{ number_format($price, 2) }}</td><td class="num">{{ number_format($amount, 2) }}</td></tr>@endforeach</tbody>
</table>
<table class="tot" style="width:320px;margin-left:auto">
    <tr><td>Amount before VAT</td><td class="num">{{ number_format($invoice->subtotal, 2) }}</td></tr>
    @if ((float) $invoice->zero_rated_net > 0)<tr><td>of which zero-rated</td><td class="num">{{ number_format($invoice->zero_rated_net, 2) }}</td></tr>@endif
    @if ((float) $invoice->exempt_net > 0)<tr><td>of which exempt</td><td class="num">{{ number_format($invoice->exempt_net, 2) }}</td></tr>@endif
    <tr><td>VAT {{ rtrim(rtrim($invoice->tax_rate, '0'), '.') ?: '0' }}%</td><td class="num">{{ number_format($invoice->tax, 2) }}</td></tr>
    <tr><td><strong>Total</strong></td><td class="num"><strong>{{ number_format($invoice->total, 2) }}</strong></td></tr>
    @if ((float) $invoice->credited > 0)<tr><td>Credit notes</td><td class="num">-{{ number_format($invoice->credited, 2) }}</td></tr>@endif
    @if ((float) $invoice->paid > 0)<tr><td>Paid</td><td class="num">-{{ number_format($invoice->paid, 2) }}</td></tr>@endif
    <tr><td><strong>Balance due</strong></td><td class="num"><strong>{{ number_format($invoice->balance, 2) }}</strong></td></tr>
</table>
@if ($qr)<div style="margin-top:16px">{!! $qr !!}</div>@endif
@foreach ($invoice->creditNotes as $n)<p>Credit note {{ $n->number }} ({{ $n->credit_date->format('Y-m-d') }}): {{ $n->reason }}, {{ number_format($n->total, 2) }} including VAT {{ number_format($n->tax, 2) }}.</p>@endforeach
</body></html>
