@extends('layouts.app')
@section('title', 'Invoices & bills')
@section('content')
<h1>Invoices & bills</h1>
<form class="filters" method="GET">
    <select name="type" onchange="this.form.submit()">
        <option value="">Invoices and bills</option>
        <option value="customer" @selected(request('type') === 'customer')>Customer invoices</option>
        <option value="vendor" @selected(request('type') === 'vendor')>Vendor bills</option>
    </select>
    <select name="status" onchange="this.form.submit()">
        <option value="">Any status</option>
        <option value="posted" @selected(request('status') === 'posted')>Open</option>
        <option value="paid" @selected(request('status') === 'paid')>Paid</option>
        <option value="credited" @selected(request('status') === 'credited')>Credited</option>
    </select>
</form>
<div class="card scroll"><table>
    <thead><tr><th>Number</th><th>Type</th><th>Partner</th><th>Date</th><th>Due</th><th class="num">Total</th><th class="num">Balance</th><th>Status</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
        <tr>
            <td><a href="{{ route('invoices.show', $i) }}">{{ $i->number }}</a></td>
            <td>{{ $i->type === 'customer' ? 'Invoice' : 'Vendor bill' }}</td>
            <td>{{ $i->partner->name }}</td>
            <td>{{ $i->invoice_date->format('Y-m-d') }}</td>
            <td>{{ $i->due_date?->format('Y-m-d') }}</td>
            <td class="num">{{ number_format($i->total, 2) }}</td>
            <td class="num">{{ number_format($i->balance, 2) }}</td>
            <td>@include('partials.status', ['status' => $i->display_status])</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">Nothing here yet. Invoices come from delivered sales orders, bills from received purchase orders.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $invoices->links() }}
@endsection
