@extends('layouts.app')
@section('title', __('Invoices & bills'))
@section('content')
<h1>{{ __('Invoices & bills') }}</h1>
<form class="filters" method="GET">
    <select name="type" onchange="this.form.submit()">
        <option value="">{{ __('Invoices and bills') }}</option>
        <option value="customer" @selected(request('type') === 'customer')>{{ __('Customer invoices') }}</option>
        <option value="vendor" @selected(request('type') === 'vendor')>{{ __('Vendor bills') }}</option>
    </select>
    <select name="status" onchange="this.form.submit()">
        <option value="">{{ __('Any status') }}</option>
        <option value="posted" @selected(request('status') === 'posted')>{{ __('Open') }}</option>
        <option value="paid" @selected(request('status') === 'paid')>{{ __('Paid') }}</option>
        <option value="credited" @selected(request('status') === 'credited')>{{ __('Credited') }}</option>
    </select>
</form>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Type') }}</th><th>{{ __('Partner') }}</th><th>{{ __('Date') }}</th><th>{{ __('Due') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Balance') }}</th><th>{{ __('Status') }}</th></tr></thead>
    <tbody>
    @forelse ($invoices as $i)
        <tr>
            <td><a href="{{ route('invoices.show', $i) }}">{{ $i->number }}</a></td>
            <td>{{ $i->type === 'customer' ? __('Invoice') : __('Vendor bill') }}</td>
            <td>{{ $i->partner->name }}</td>
            <td>{{ $i->invoice_date->format('Y-m-d') }}</td>
            <td>{{ $i->due_date?->format('Y-m-d') }}</td>
            <td class="num">{{ number_format($i->total, 2) }}</td>
            <td class="num">{{ number_format($i->balance, 2) }}</td>
            <td>@include('partials.status', ['status' => $i->display_status])</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">{{ __('Nothing here yet. Invoices come from delivered sales orders, bills from received purchase orders.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $invoices->links() }}
@endsection
