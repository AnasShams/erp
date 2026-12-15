@extends('layouts.app')
@section('title', $type === 'customer' ? 'Receivables ageing' : 'Payables ageing')
@section('content')
<div class="bar"><h1>{{ $type === 'customer' ? 'Receivables ageing (who owes us)' : 'Payables ageing (whom we owe)' }}</h1><button class="btn ghost sm" onclick="window.print()">Print / save as PDF</button></div>
<form class="filters" method="GET">
    <select name="type"><option value="customer" @selected($type === 'customer')>Customers</option><option value="vendor" @selected($type === 'vendor')>Vendors</option></select>
    As of <input type="date" name="as_of" value="{{ $asOf }}"><button class="btn ghost sm">Show</button>
</form>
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
