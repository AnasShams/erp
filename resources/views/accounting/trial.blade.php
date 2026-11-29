@extends('layouts.app')
@section('title', 'Trial balance')
@section('content')
<h1>Trial balance</h1>
@php
    $totalDebit = $rows->sum('debit');
    $totalCredit = $rows->sum('credit');
    $revenue = $rows->where('type', 'revenue')->sum(fn ($r) => $r->credit - $r->debit);
    $expense = $rows->where('type', 'expense')->sum(fn ($r) => $r->debit - $r->credit);
@endphp
<div class="card scroll"><table>
    <thead><tr><th>Code</th><th>Account</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
        <tr><td>{{ $r->code }}</td><td>{{ $r->name }}</td><td class="num">{{ number_format($r->debit, 2) }}</td><td class="num">{{ number_format($r->credit, 2) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="2">Totals</td><td class="num">{{ number_format($totalDebit, 2) }}</td><td class="num">{{ number_format($totalCredit, 2) }}</td></tr></tfoot>
</table>
<p>
    @if (abs($totalDebit - $totalCredit) < 0.005)
        <span class="badge paid">Balanced</span> Debits equal credits, as double-entry bookkeeping requires.
    @else
        <span class="badge cancelled">Out of balance</span> Something posted unevenly.
    @endif
</p></div>
<div class="grid">
    <div class="stat"><div class="n">{{ number_format($revenue, 2) }}</div><div class="l">Revenue</div></div>
    <div class="stat"><div class="n">{{ number_format($expense, 2) }}</div><div class="l">Expenses (incl. cost of goods sold)</div></div>
    <div class="stat"><div class="n">{{ number_format($revenue - $expense, 2) }}</div><div class="l">Profit</div></div>
</div>
@endsection
