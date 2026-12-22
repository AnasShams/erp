@php $b = fn (string $k, array $r = []) => \App\Support\Locale::both($k, $r); $isTax = $invoice->type === 'customer'; @endphp
<!DOCTYPE html>
<html lang="en" dir="ltr"><head><meta charset="utf-8"><title>{{ $invoice->number }}</title>
<style>
*{box-sizing:border-box}
body{font:13px/1.45 'IBM Plex Sans',system-ui,sans-serif;color:#0f172a;max-width:794px;margin:20px auto;padding:0 16px}
h1{font-size:20px;margin:0}.muted{color:#475569}.num{text-align:end}.ar{direction:rtl}
.head{width:100%;border-collapse:collapse;border-bottom:3px solid #0f172a}.head td{padding:0 0 12px;vertical-align:top;border:0}.head td+td{text-align:end}
.meta{border-collapse:collapse}.meta td{padding:2px 0 2px 14px;border:0}.meta td:first-child{color:#475569;padding-left:0}
.parties{width:100%;border-collapse:separate;border-spacing:8px 0;margin:14px -8px}.parties td{width:50%;vertical-align:top;padding:10px 12px;border:1px solid #cbd5e1;border-radius:4px}
.pay{width:100%;border-collapse:separate;border-spacing:0;color:#0f172a;margin-bottom:8px}.pay td{border:1px solid #cbd5e1;padding:8px 10px}.h2{font-size:10px;text-transform:uppercase;letter-spacing:.04em;color:#475569;margin:0 0 4px;font-weight:bold}
.parties .h2{font-size:11px;margin:0 0 6px}
.parties strong{font-size:14px}.parties div{margin-top:1px}
table.lines{width:100%;border-collapse:collapse;margin:6px 0 12px}
table.lines th{background:#f1f5f9;border:1px solid #cbd5e1;padding:6px 8px;text-align:start;font-size:11px}
table.lines td{border:1px solid #e2e8f0;padding:6px 8px;vertical-align:top}.lines .num{text-align:end}
.bottom{width:100%;border-collapse:collapse}.bottom>tbody>tr>td{vertical-align:top;border:0;padding:0}
table.tot{border-collapse:collapse;width:320px;margin-inline-start:auto}.tot td{padding:4px 8px;border-bottom:1px solid #e2e8f0}.tot .grand td{border-top:2px solid #0f172a;border-bottom:2px solid #0f172a;font-weight:700;font-size:14px}
.warn{border:2px solid #b45309;padding:8px;color:#b45309;margin-bottom:12px}
.foot{margin-top:18px;padding-top:8px;border-top:1px solid #cbd5e1;font-size:11px;color:#64748b}
@media print{.no-print{display:none}}
</style>
@if ($pdf)<style>
/* the PDF writer does not know logical properties or the page's font */
body{font-family:dejavusans,sans-serif;font-size:11px;max-width:none;margin:0;padding:0}.num,.head td+td{text-align:right}th,.lines th{text-align:left}.lines .num{text-align:right}
.tot{margin-left:auto}h1{font-size:18px}.parties h2,.h2{font-size:9px}.parties strong{font-size:12px}
</style>@endif
</head><body>
@unless ($pdf)<p class="no-print"><button onclick="window.print()">{{ __('Print') }}</button> <a href="{{ route('invoices.pdf', $invoice) }}">{{ __('Download PDF') }}</a> <a href="{{ route('invoices.show', $invoice) }}">{{ __('Back') }}</a></p>@endunless
@if (! empty($notice))<p class="warn"><strong>{{ $notice }}</strong></p>@endif

<table class="head"><tr><td>
        <h1>{{ $isTax ? ((float) $invoice->tax > 0 ? $b('Tax invoice') : $b('Invoice')) : $b('Vendor bill') }}</h1>
        <table class="meta">
            <tr><td>{{ $b('Invoice no.') }}</td><td><strong>{{ $invoice->number }}</strong></td></tr>
            <tr><td>{{ $b('Date of issue') }}</td><td>{{ $invoice->invoice_date->format('Y-m-d') }}</td></tr>
            <tr><td>{{ $b('Date of supply') }}</td><td>{{ $invoice->invoice_date->format('Y-m-d') }}</td></tr>
            @if ($invoice->due_date)<tr><td>{{ $b('Due date') }}</td><td>{{ $invoice->due_date->format('Y-m-d') }}</td></tr>@endif
            <tr><td>{{ $b('Currency') }}</td><td>SAR</td></tr>
        </table>
    </td><td>@if ($qr){!! preg_replace('/^<\?xml.*?\?>\s*/s', '', $qr) !!}@endif</td></tr></table>

<table class="parties"><tr>
    @foreach ([[$b('Seller'), $seller], [$b('Buyer'), $buyer]] as [$title, $p])
    <td>
        <div class="h2">{{ $title }}</div>
        <strong>{{ $p['name'] }}</strong>
        @foreach ($p['address'] as $l)<div>{{ $l }}</div>@endforeach
        @if ($p['vat'])<div>{{ $b('VAT no.') }}: <strong>{{ $p['vat'] }}</strong></div>@endif
        @foreach ($p['ids'] as $k => $v)<div>{{ $b($k) }}: {{ $v }}</div>@endforeach
    </td>
    @endforeach
</tr></table>

<table class="lines">
    <thead><tr><th style="width:32px">#</th><th>{{ $b('Item') }}</th><th class="num">{{ $b('Qty') }}</th><th class="num">{{ $b('Price') }}</th><th class="num">{{ $b('Amount') }}</th></tr></thead>
    <tbody>@foreach ($lines as $i => [$name, $qty, $price, $amount])<tr><td>{{ $i + 1 }}</td><td>{{ $name }}</td><td class="num">{{ rtrim(rtrim($qty, '0'), '.') }}</td><td class="num">{{ number_format($price, 2) }}</td><td class="num">{{ number_format($amount, 2) }}</td></tr>@endforeach</tbody>
</table>

<table class="bottom"><tr><td class="muted" style="padding-inline-end:14px">
        @if (! empty($bank))
        <table class="pay"><tr><td>
            <div class="h2">{{ $b('Payment details') }}</div>
            @if (! empty($bank['bank_name']))<div>{{ $b('Bank') }}: {{ $bank['bank_name'] }}</div>@endif
            @if (! empty($bank['account_name']))<div>{{ $b('Account name') }}: {{ $bank['account_name'] }}</div>@endif
            @if (! empty($bank['iban']))<div>IBAN: <strong>{{ trim(chunk_split($bank['iban'], 4, ' ')) }}</strong></div>@endif
            @if (! empty($bank['payment_terms']))<div style="margin-top:6px"><span class="muted">{{ $b('Payment terms') }}</span><br>{{ $bank['payment_terms'] }}</div>@endif
        </td></tr></table>
        @endif
        @foreach ($invoice->creditNotes as $n)<p>{{ $b('Credit note :number (:date): :reason, :total including VAT :tax.', ['number' => $n->number, 'date' => $n->credit_date->format('Y-m-d'), 'reason' => $n->reason, 'total' => number_format($n->total, 2), 'tax' => number_format($n->tax, 2)]) }}</p>@endforeach
    </td><td style="width:330px">
    <table class="tot">
        <tr><td>{{ $b('Amount before VAT') }}</td><td class="num">{{ number_format($invoice->subtotal, 2) }}</td></tr>
        @if ((float) $invoice->zero_rated_net > 0)<tr><td>{{ $b('of which zero-rated') }}</td><td class="num">{{ number_format($invoice->zero_rated_net, 2) }}</td></tr>@endif
        @if ((float) $invoice->exempt_net > 0)<tr><td>{{ $b('of which exempt') }}</td><td class="num">{{ number_format($invoice->exempt_net, 2) }}</td></tr>@endif
        <tr><td>{{ $b('VAT :tax_rate%', ['tax_rate' => rtrim(rtrim($invoice->tax_rate, '0'), '.') ?: '0']) }}</td><td class="num">{{ number_format($invoice->tax, 2) }}</td></tr>
        <tr class="grand"><td>{{ $b('Total') }}</td><td class="num">{{ number_format($invoice->total, 2) }}</td></tr>
        @if ((float) $invoice->credited > 0)<tr><td>{{ $b('Credit notes') }}</td><td class="num">-{{ number_format($invoice->credited, 2) }}</td></tr>@endif
        @if ((float) $invoice->paid > 0)<tr><td>{{ $b('Paid') }}</td><td class="num">-{{ number_format($invoice->paid, 2) }}</td></tr>@endif
        <tr><td><strong>{{ $b('Balance due') }}</strong></td><td class="num"><strong>{{ number_format($invoice->balance, 2) }}</strong></td></tr>
    </table>
    </td></tr></table>
<div class="foot">{{ $seller['name'] }}@if ($seller['vat']) · {{ $b('VAT no.') }} {{ $seller['vat'] }}@endif · {{ $invoice->number }}</div>
</body></html>
