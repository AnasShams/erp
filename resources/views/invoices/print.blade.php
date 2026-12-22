<!DOCTYPE html>
<html lang="en" dir="ltr"><head><meta charset="utf-8"><title>{{ $invoice->number }}</title>
<style>
body{font:14px/1.5 'IBM Plex Sans',system-ui,sans-serif;color:#0f172a;max-width:780px;margin:24px auto;padding:0 16px}
table{width:100%;border-collapse:collapse;margin:16px 0}th,td{padding:6px 8px;border-bottom:1px solid #ddd;text-align:start}.num{text-align:end}
.top{display:flex;justify-content:space-between}h1{margin:0 0 4px}.tot td{border:0;padding:2px 8px}@media print{.no-print{display:none}}
</style></head><body>
<p class="no-print"><button onclick="window.print()">{{ __('Print / save as PDF') }}</button> <a href="{{ route('invoices.show', $invoice) }}">{{ __('Back') }}</a></p>
@if (! empty($notice))<p style="border:2px solid #b45309;padding:8px;color:#b45309"><strong>{{ $notice }}</strong></p>@endif
<div class="top">
    <div><h1>{{ $invoice->type === 'customer' ? ((float) $invoice->tax > 0 ? \App\Support\Locale::both('Tax invoice') : \App\Support\Locale::both('Invoice')) : \App\Support\Locale::both('Vendor bill') }} {{ $invoice->number }}</h1>
        {{ \App\Support\Locale::both('Date') }} {{ $invoice->invoice_date->format('Y-m-d') }}@if ($invoice->due_date), {{ \App\Support\Locale::both('due') }} {{ $invoice->due_date->format('Y-m-d') }}@endif</div>
    <div class="num"><strong>{{ $company->name }}</strong>@if (! empty($company->settings['vat']['number']))<br>{{ \App\Support\Locale::both('VAT no.') }} {{ $company->settings['vat']['number'] }}@endif</div>
</div>
<p><strong>{{ $invoice->type === 'customer' ? \App\Support\Locale::both('Bill to') : \App\Support\Locale::both('From') }}:</strong> {{ $invoice->partner->name }}</p>
<table>
    <thead><tr><th>{{ \App\Support\Locale::both('Item') }}</th><th class="num">{{ \App\Support\Locale::both('Qty') }}</th><th class="num">{{ \App\Support\Locale::both('Price') }}</th><th class="num">{{ \App\Support\Locale::both('Amount') }}</th></tr></thead>
    <tbody>@foreach ($lines as [$name, $qty, $price, $amount])<tr><td>{{ $name }}</td><td class="num">{{ rtrim(rtrim($qty, '0'), '.') }}</td><td class="num">{{ number_format($price, 2) }}</td><td class="num">{{ number_format($amount, 2) }}</td></tr>@endforeach</tbody>
</table>
<table class="tot" style="width:320px;margin-inline-start:auto">
    <tr><td>{{ \App\Support\Locale::both('Amount before VAT') }}</td><td class="num">{{ number_format($invoice->subtotal, 2) }}</td></tr>
    @if ((float) $invoice->zero_rated_net > 0)<tr><td>{{ \App\Support\Locale::both('of which zero-rated') }}</td><td class="num">{{ number_format($invoice->zero_rated_net, 2) }}</td></tr>@endif
    @if ((float) $invoice->exempt_net > 0)<tr><td>{{ \App\Support\Locale::both('of which exempt') }}</td><td class="num">{{ number_format($invoice->exempt_net, 2) }}</td></tr>@endif
    <tr><td>{{ \App\Support\Locale::both('VAT :tax_rate%', ['tax_rate' => rtrim(rtrim($invoice->tax_rate, '0'), '.') ?: '0']) }}</td><td class="num">{{ number_format($invoice->tax, 2) }}</td></tr>
    <tr><td><strong>{{ \App\Support\Locale::both('Total') }}</strong></td><td class="num"><strong>{{ number_format($invoice->total, 2) }}</strong></td></tr>
    @if ((float) $invoice->credited > 0)<tr><td>{{ \App\Support\Locale::both('Credit notes') }}</td><td class="num">-{{ number_format($invoice->credited, 2) }}</td></tr>@endif
    @if ((float) $invoice->paid > 0)<tr><td>{{ \App\Support\Locale::both('Paid') }}</td><td class="num">-{{ number_format($invoice->paid, 2) }}</td></tr>@endif
    <tr><td><strong>{{ \App\Support\Locale::both('Balance due') }}</strong></td><td class="num"><strong>{{ number_format($invoice->balance, 2) }}</strong></td></tr>
</table>
@if ($qr)<div style="margin-top:16px">{!! $qr !!}</div>@endif
@foreach ($invoice->creditNotes as $n)<p>{{ \App\Support\Locale::both('Credit note :number (:date): :reason, :total including VAT :tax.', ['number' => $n->number, 'date' => $n->credit_date->format('Y-m-d'), 'reason' => $n->reason, 'total' => number_format($n->total, 2), 'tax' => number_format($n->tax, 2)]) }}</p>@endforeach
</body></html>
