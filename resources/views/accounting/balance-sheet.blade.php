@extends('layouts.app')
@section('title', __('Balance sheet'))
@section('content')
<div class="bar"><h1>{{ __('Balance sheet') }}</h1><button class="btn ghost sm" onclick="window.print()">{{ __('Print / save as PDF') }}</button></div>
<form class="filters" method="GET">{{ __('As of') }} <input type="date" name="as_of" value="{{ $asOf }}"><button class="btn ghost sm">{{ __('Show') }}</button></form>
<p class="print-only">{{ __(':name, as of :asof', ['name' => $currentCompany->name, 'asof' => $asOf]) }}</p>
@php $block = fn ($title, $rows) => compact('title', 'rows'); @endphp
<div class="card scroll"><table>
    <thead><tr><th colspan="2">{{ __('Assets') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
    <tbody>@foreach ($assets as $r)<tr><td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['amount'], 2) }}</td></tr>@endforeach</tbody>
    <tfoot><tr><td colspan="2"><strong>{{ __('Total assets') }}</strong></td><td class="num"><strong>{{ number_format($totalAssets, 2) }}</strong></td></tr></tfoot>
</table></div>
<div class="card scroll"><table>
    <thead><tr><th colspan="2">{{ __('Liabilities') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
    <tbody>@foreach ($liabilities as $r)<tr><td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['amount'], 2) }}</td></tr>@endforeach</tbody>
    <thead><tr><th colspan="2">{{ __('Equity') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
    <tbody>@foreach ($equity as $r)<tr><td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['amount'], 2) }}</td></tr>@endforeach
        <tr><td></td><td>{{ __('Profit to date (not yet closed)') }}</td><td class="num">{{ number_format($profit, 2) }}</td></tr></tbody>
    <tfoot><tr><td colspan="2"><strong>{{ __('Total liabilities and equity') }}</strong></td><td class="num"><strong>{{ number_format($totalOther, 2) }}</strong></td></tr></tfoot>
</table></div>
@if (bccomp($totalAssets, $totalOther, 2) !== 0)<p><span class="badge cancelled">{{ __('Out of balance') }}</span> {{ __('Something posted unevenly.') }}</p>@endif
@endsection
