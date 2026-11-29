@extends('layouts.app')
@section('title', 'Sales orders')
@section('content')
<div class="bar"><h1>Sales orders</h1>@can('sales.create')<a class="btn" href="{{ route('sales.create') }}">New sales order</a>@endcan</div>
<form class="filters" method="GET">
    <select name="status" onchange="this.form.submit()">
        <option value="">All statuses</option>
        @foreach (['draft', 'confirmed', 'delivered', 'invoiced', 'cancelled'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach
    </select>
</form>
<div class="card scroll"><table>
    <thead><tr><th>Number</th><th>Date</th><th>Customer</th><th class="num">Total</th><th>Status</th></tr></thead>
    <tbody>
    @forelse ($orders as $o)
        <tr>
            <td><a href="{{ route('sales.show', $o) }}">{{ $o->number }}</a></td>
            <td>{{ $o->order_date->format('Y-m-d') }}</td><td>{{ $o->partner->name }}</td>
            <td class="num">{{ number_format($o->total, 2) }}</td>
            <td>@include('partials.status', ['status' => $o->status])</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No sales orders yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $orders->links() }}
@endsection
