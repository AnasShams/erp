@extends('layouts.app')
@section('title', 'VAT report')
@section('content')
<h1>VAT report</h1>
<form class="filters" method="GET">
    <input type="date" name="from" value="{{ $from }}"> to <input type="date" name="to" value="{{ $to }}"><button class="btn ghost sm">Show</button>
</form>
<div class="card scroll"><table>
    <thead><tr><th></th><th class="num">Amount before VAT</th><th class="num">VAT</th></tr></thead>
    <tbody>
        <tr><td>Sales (customer invoices less credit notes)</td><td class="num">{{ number_format($output['net'], 2) }}</td><td class="num">{{ number_format($output['vat'], 2) }}</td></tr>
        <tr><td>Purchases (vendor bills less credit notes)</td><td class="num">{{ number_format($input['net'], 2) }}</td><td class="num">{{ number_format($input['vat'], 2) }}</td></tr>
    </tbody>
    <tfoot><tr><td colspan="2"><strong>{{ (float) $payable >= 0 ? 'VAT to pay' : 'VAT to reclaim' }}</strong></td><td class="num"><strong>{{ number_format(abs($payable), 2) }}</strong></td></tr></tfoot>
</table></div>
<div class="card scroll"><table>
    <thead><tr><th>By VAT treatment (before VAT)</th><th class="num">Sales</th><th class="num">Purchases</th></tr></thead>
    <tbody>
        <tr><td>Standard-rated</td><td class="num">{{ number_format($salesBy['standard'], 2) }}</td><td class="num">{{ number_format($purchasesBy['standard'], 2) }}</td></tr>
        <tr><td>Zero-rated</td><td class="num">{{ number_format($salesBy['zero'], 2) }}</td><td class="num">{{ number_format($purchasesBy['zero'], 2) }}</td></tr>
        <tr><td>Exempt</td><td class="num">{{ number_format($salesBy['exempt'], 2) }}</td><td class="num">{{ number_format($purchasesBy['exempt'], 2) }}</td></tr>
        <tr><td>Less credit notes</td><td class="num">-{{ number_format($salesBy['credits'], 2) }}</td><td class="num">-{{ number_format($purchasesBy['credits'], 2) }}</td></tr>
    </tbody>
</table></div>
<p class="muted">Counted by invoice date. Void documents are left out. This is a working summary, not the filed return.</p>
@endsection
