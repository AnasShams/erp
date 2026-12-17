@extends('layouts.app')
@section('title', $type === 'customer' ? 'Receivables ageing' : 'Payables ageing')
@section('content')
<div class="bar"><h1>{{ $type === 'customer' ? 'Receivables ageing (who owes us)' : 'Payables ageing (whom we owe)' }}</h1><button class="btn ghost sm" onclick="window.print()">Print / save as PDF</button></div>
<form class="filters" method="GET">
    <select name="type"><option value="customer" @selected($type === 'customer')>Customers</option><option value="vendor" @selected($type === 'vendor')>Vendors</option></select>
    As of <input type="date" name="as_of" value="{{ $asOf }}"><button class="btn ghost sm">Show</button>
</form>
@if ((float) $totals['total'] > 0)
@php $colors = ['current' => '#1e3a8a', 'd30' => '#ca8a04', 'd60' => '#c2410c', 'd90' => '#b91c1c', 'over' => '#7f1d1d']; @endphp
<div class="card">
    <div class="stack" role="img" aria-label="Open balance by age">@foreach ($buckets as $k => $label)@if ((float) $totals[$k] > 0)<span style="width:{{ 100 * $totals[$k] / $totals['total'] }}%;background:{{ $colors[$k] }}" title="{{ $label }}: {{ number_format($totals[$k], 2) }}"></span>@endif @endforeach</div>
    <div class="keys">@foreach ($buckets as $k => $label)<span><i style="background:{{ $colors[$k] }}"></i>{{ $label }} {{ number_format($totals[$k], 2) }}</span>@endforeach</div>
</div>
@endif
<div class="card scroll"><table>
    <thead><tr><th>{{ $type === 'customer' ? 'Customer' : 'Vendor' }}</th>@foreach ($buckets as $label)<th class="num">{{ $label }}</th>@endforeach<th class="num">Total</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td>{{ $r['name'] }}</td>@foreach ($buckets as $k => $label)<td class="num">{{ number_format($r[$k], 2) }}</td>@endforeach<td class="num">{{ number_format($r['total'], 2) }}</td></tr>
    @empty<tr><td colspan="{{ count($buckets) + 2 }}" class="muted">Nothing is owed.</td></tr>@endforelse
    </tbody>
    <tfoot><tr><td>Total</td>@foreach ($buckets as $k => $label)<td class="num">{{ number_format($totals[$k], 2) }}</td>@endforeach<td class="num">{{ number_format($totals['total'], 2) }}</td></tr></tfoot>
</table></div>
<p class="muted">Open balance of posted documents, by days past the due date.</p>
@endsection
