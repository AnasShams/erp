@extends('layouts.app')
@section('title', __('Chart of accounts'))
@section('content')
<h1>{{ __('Chart of accounts') }}</h1>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Account') }}</th><th>{{ __('Type') }}</th><th class="num">{{ __('Balance') }}</th></tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @php
            // Assets and expenses grow with debits; the others grow with credits.
            $balance = in_array($r->type, ['asset', 'expense']) ? $r->debit - $r->credit : $r->credit - $r->debit;
        @endphp
        <tr><td>{{ $r->code }}</td><td>{{ $r->name }}</td><td>{{ __(ucfirst($r->type)) }}</td><td class="num">{{ number_format($balance, 2) }}</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
