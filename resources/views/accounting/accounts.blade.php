@extends('layouts.app')
@section('title', 'Chart of accounts')
@section('content')
<h1>Chart of accounts</h1>
<div class="card scroll"><table>
    <thead><tr><th>Code</th><th>Account</th><th>Type</th><th class="num">Balance</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @php
            // Assets and expenses grow with debits; the others grow with credits.
            $balance = in_array($r->type, ['asset', 'expense']) ? $r->debit - $r->credit : $r->credit - $r->debit;
        @endphp
        <tr><td>{{ $r->code }}</td><td>{{ $r->name }}</td><td>{{ ucfirst($r->type) }}</td><td class="num">{{ number_format($balance, 2) }}</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
