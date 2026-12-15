@extends('layouts.app')
@section('title', 'Profit and loss')
@section('content')
<div class="bar"><h1>Profit and loss</h1><button class="btn ghost sm" onclick="window.print()">Print / save as PDF</button></div>
<form class="filters" method="GET"><input type="date" name="from" value="{{ $from }}"> to <input type="date" name="to" value="{{ $to }}"><button class="btn ghost sm">Show</button></form>
<p class="print-only">{{ $currentCompany->name }}, {{ $from }} to {{ $to }}</p>
<div class="card scroll"><table>
    <thead><tr><th colspan="2">Revenue</th><th class="num">Amount</th></tr></thead>
    <tbody>@forelse ($revenue as $r)<tr><td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['amount'], 2) }}</td></tr>@empty<tr><td colspan="3" class="muted">None</td></tr>@endforelse</tbody>
    <thead><tr><th colspan="2">Expenses</th><th class="num">Amount</th></tr></thead>
    <tbody>@forelse ($expenses as $r)<tr><td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['amount'], 2) }}</td></tr>@empty<tr><td colspan="3" class="muted">None</td></tr>@endforelse</tbody>
    <tfoot><tr><td colspan="2"><strong>{{ (float) $profit >= 0 ? 'Net profit' : 'Net loss' }}</strong></td><td class="num"><strong>{{ number_format($profit, 2) }}</strong></td></tr></tfoot>
</table></div>
<p class="muted">From posted journal entries in the period. VAT is not part of revenue or expenses.</p>
@endsection
