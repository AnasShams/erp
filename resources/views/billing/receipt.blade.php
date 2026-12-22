@php $b = fn (string $k, array $r = []) => \App\Support\Locale::both($k, $r); @endphp
<!DOCTYPE html>
<html lang="en" dir="ltr"><head><meta charset="utf-8"><title>{{ $payment->receipt_number }}</title>
<style>
body{font-family:dejavusans,sans-serif;font-size:11px;color:#0f172a}
h1{font-size:18px;margin:0 0 6px}table{width:100%;border-collapse:collapse}td,th{padding:6px 8px;vertical-align:top}
.head{border-bottom:3px solid #0f172a}.head td{padding:0 0 10px}.meta td{padding:2px 0}.meta td:first-child{color:#475569;width:130px}
.box td{border:1px solid #cbd5e1;width:50%}.lbl{font-size:9px;color:#475569;font-weight:bold}
.lines th{background:#f1f5f9;border:1px solid #cbd5e1;text-align:left;font-size:10px}.lines td{border:1px solid #e2e8f0}.r{text-align:right}
.note{margin-top:18px;padding-top:8px;border-top:1px solid #cbd5e1;font-size:10px;color:#64748b}
</style></head><body>
<table class="head"><tr><td>
    <h1>{{ $b('Payment receipt') }}</h1>
    <table class="meta">
        <tr><td>{{ $b('Receipt no.') }}</td><td><strong>{{ $payment->receipt_number }}</strong></td></tr>
        <tr><td>{{ $b('Date paid') }}</td><td>{{ $payment->paid_at->format('Y-m-d') }}</td></tr>
        <tr><td>{{ $b('Currency') }}</td><td>{{ $payment->currency }}</td></tr>
    </table>
</td></tr></table>
<br>
<table class="box"><tr>
    <td><div class="lbl">{{ $b('Issued by') }}</div><strong>{{ $issuer['name'] ?: config('app.name') }}</strong>
        @if ($issuer['address'])<div>{{ $issuer['address'] }}</div>@endif
        @if ($issuer['vat'])<div>{{ $b('VAT no.') }}: {{ $issuer['vat'] }}</div>@endif
        @if ($issuer['cr'])<div>{{ $b('CR no.') }}: {{ $issuer['cr'] }}</div>@endif</td>
    <td><div class="lbl">{{ $b('Received from') }}</div><strong>{{ $org->name }}</strong>
        @if ($payer)<div>{{ $b('Paid by') }}: {{ $payer->name }}, {{ $payer->email }}</div>@endif</td>
</tr></table>
<br>
<table class="lines">
    <thead><tr><th>{{ $b('Description') }}</th><th>{{ $b('Period') }}</th><th class="r">{{ $b('Amount') }}</th></tr></thead>
    <tbody><tr><td>{{ $payment->plan?->name }} · {{ $b($payment->billing_cycle === 'yearly' ? 'yearly subscription' : 'monthly subscription') }}</td>
        <td>{{ $from->format('Y-m-d') }} → {{ $payment->period_ends_at->format('Y-m-d') }}</td><td class="r">{{ number_format($payment->amount, 2) }}</td></tr>
        <tr><td colspan="2" class="r"><strong>{{ $b('Paid') }}</strong></td><td class="r"><strong>{{ number_format($payment->amount, 2) }} {{ $payment->currency }}</strong></td></tr></tbody>
</table>
<p style="margin-top:8px">{{ $b('Payment reference') }}: {{ $payment->tap_charge_id }}</p>
<div class="note">{{ $b('This is a receipt for a payment received. It is not a tax invoice.') }}</div>
</body></html>
