@extends('layouts.app')
@section('title', $order->number)
@section('content')
<div class="bar">
    <h1>{{ $order->number }} @include('partials.status', ['status' => $order->status])</h1>
    <div class="actions">
        @if ($order->status === 'draft')
            @can('purchase.confirm')
            <form method="POST" action="{{ route('purchases.confirm', $order) }}">@csrf<button class="btn">{{ __('Confirm') }}</button></form>
            @endcan
            @can('purchase.cancel')
            <form method="POST" action="{{ route('purchases.destroy', $order) }}" onsubmit="return confirm(@js(__('Delete this draft?')))">@csrf @method('DELETE')<button class="btn danger">{{ __('Delete') }}</button></form>
            @endcan
        @endif
        @if ($order->status === 'confirmed')
            @can('purchase.receive')
            <form method="POST" action="{{ route('purchases.receive', $order) }}">@csrf<button class="btn ok">{{ __('Receive goods') }}</button></form>
            @endcan
        @endif
        @if ($order->status === 'received')
            @can('purchase.bill')
            <form method="POST" action="{{ route('purchases.bill', $order) }}">@csrf<button class="btn ok">{{ __('Create vendor bill') }}</button></form>
            @endcan
            @can('purchase.reverse_receipt')
            <form method="POST" action="{{ route('purchases.reverse-receipt', $order) }}" onsubmit="return confirm(@js(__('Take these goods back out of stock?')))">@csrf<button class="btn ghost">{{ __('Reverse receipt') }}</button></form>
            @endcan
        @endif
        @if (in_array($order->status, ['draft', 'confirmed']))
            @can('purchase.cancel')
            <form method="POST" action="{{ route('purchases.cancel', $order) }}" onsubmit="return confirm(@js(__('Cancel this order?')))">@csrf<button class="btn ghost">{{ __('Cancel order') }}</button></form>
            @endcan
        @endif
    </div>
</div>

<div class="card">
    <dl class="kv">
        <dt>{{ __('Supplier') }}</dt><dd>{{ $order->partner->name }}</dd>
        <dt>{{ __('Warehouse') }}</dt><dd>{{ $order->warehouse->code }} · {{ $order->warehouse->name }}</dd>
        <dt>{{ __('Order date') }}</dt><dd>{{ $order->order_date->format('Y-m-d') }}</dd>
        @if ($order->notes)<dt>{{ __('Notes') }}</dt><dd>{{ $order->notes }}</dd>@endif
        @if ($order->invoice && auth()->user()->can('invoice.view_vendor'))<dt>{{ __('Vendor bill') }}</dt><dd><a href="{{ route('invoices.show', $order->invoice) }}">{{ $order->invoice->number }}</a></dd>@endif
    </dl>
</div>

<div class="card scroll"><table>
    <thead><tr><th>{{ __('Product') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Line total') }}</th></tr></thead>
    <tbody>
    @foreach ($order->lines as $l)
        <tr>
            <td>{{ $l->product->sku }} · {{ $l->product->name }}</td>
            <td class="num">{{ rtrim(rtrim($l->quantity, '0'), '.') }}</td>
            <td class="num">{{ number_format($l->unit_cost, 2) }}</td>
            <td class="num">{{ number_format($l->line_total, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="3" class="num">{{ __('Total') }}</td><td class="num">{{ number_format($order->total, 2) }}</td></tr></tfoot>
</table></div>
<p><a href="{{ route('purchases.index') }}">{{ __('← Back to purchase orders') }}</a></p>
@endsection
