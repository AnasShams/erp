@extends('layouts.app')
@section('title', $order->number)
@section('content')
<div class="bar">
    <h1>{{ $order->number }} @include('partials.status', ['status' => $order->status])</h1>
    <div class="actions">
        @if ($order->status === 'draft')
            @can('purchase.confirm')
            <form method="POST" action="{{ route('purchases.confirm', $order) }}">@csrf<button class="btn">Confirm</button></form>
            @endcan
            @can('purchase.cancel')
            <form method="POST" action="{{ route('purchases.destroy', $order) }}" onsubmit="return confirm('Delete this draft?')">@csrf @method('DELETE')<button class="btn danger">Delete</button></form>
            @endcan
        @endif
        @if ($order->status === 'confirmed')
            @can('purchase.receive')
            <form method="POST" action="{{ route('purchases.receive', $order) }}">@csrf<button class="btn ok">Receive goods</button></form>
            @endcan
        @endif
        @if ($order->status === 'received')
            @can('purchase.bill')
            <form method="POST" action="{{ route('purchases.bill', $order) }}">@csrf<button class="btn ok">Create vendor bill</button></form>
            @endcan
            @can('purchase.reverse_receipt')
            <form method="POST" action="{{ route('purchases.reverse-receipt', $order) }}" onsubmit="return confirm('Take these goods back out of stock?')">@csrf<button class="btn ghost">Reverse receipt</button></form>
            @endcan
        @endif
        @if (in_array($order->status, ['draft', 'confirmed']))
            @can('purchase.cancel')
            <form method="POST" action="{{ route('purchases.cancel', $order) }}" onsubmit="return confirm('Cancel this order?')">@csrf<button class="btn ghost">Cancel order</button></form>
            @endcan
        @endif
    </div>
</div>

<div class="card">
    <dl class="kv">
        <dt>Supplier</dt><dd>{{ $order->partner->name }}</dd>
        <dt>Warehouse</dt><dd>{{ $order->warehouse->code }} · {{ $order->warehouse->name }}</dd>
        <dt>Order date</dt><dd>{{ $order->order_date->format('Y-m-d') }}</dd>
        @if ($order->notes)<dt>Notes</dt><dd>{{ $order->notes }}</dd>@endif
        @if ($order->invoice && auth()->user()->can('invoice.view_vendor'))<dt>Vendor bill</dt><dd><a href="{{ route('invoices.show', $order->invoice) }}">{{ $order->invoice->number }}</a></dd>@endif
    </dl>
</div>

<div class="card scroll"><table>
    <thead><tr><th>Product</th><th class="num">Qty</th><th class="num">Unit cost</th><th class="num">Line total</th></tr></thead>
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
    <tfoot><tr><td colspan="3" class="num">Total</td><td class="num">{{ number_format($order->total, 2) }}</td></tr></tfoot>
</table></div>
<p><a href="{{ route('purchases.index') }}">&larr; Back to purchase orders</a></p>
@endsection
