@extends('layouts.app')
@section('title', $order->number)
@section('content')
<div class="bar">
    <h1>{{ $order->number }} @include('partials.status', ['status' => $order->status])</h1>
    <div class="actions">
        @if ($order->status === 'draft')
            @can('sales.confirm')
            <form method="POST" action="{{ route('sales.confirm', $order) }}">@csrf<button class="btn">{{ __('Confirm') }}</button></form>
            @endcan
            @can('sales.cancel')
            <form method="POST" action="{{ route('sales.destroy', $order) }}" onsubmit="return confirm(@js(__('Delete this draft?')))">@csrf @method('DELETE')<button class="btn danger">{{ __('Delete') }}</button></form>
            @endcan
        @endif
        @if ($order->status === 'confirmed')
            @can('sales.deliver')
            <form method="POST" action="{{ route('sales.deliver', $order) }}">@csrf<button class="btn ok">{{ __('Deliver goods') }}</button></form>
            @endcan
        @endif
        @if ($order->status === 'delivered')
            @can('sales.invoice')
            <form method="POST" action="{{ route('sales.invoice', $order) }}">@csrf<button class="btn ok">{{ __('Create invoice') }}</button></form>
            @endcan
            @can('sales.return')
            <form method="POST" action="{{ route('sales.return', $order) }}" onsubmit="return confirm(@js(__('Put the goods back into stock and cancel the cost of goods sold entry?')))">@csrf<button class="btn ghost">{{ __('Reverse delivery') }}</button></form>
            @endcan
        @endif
        @if (in_array($order->status, ['draft', 'confirmed']))
            @can('sales.cancel')
            <form method="POST" action="{{ route('sales.cancel', $order) }}" onsubmit="return confirm(@js(__('Cancel this order?')))">@csrf<button class="btn ghost">{{ __('Cancel order') }}</button></form>
            @endcan
        @endif
    </div>
</div>

<div class="card">
    <dl class="kv">
        <dt>{{ __('Customer') }}</dt><dd>{{ $order->partner->name }}</dd>
        <dt>{{ __('Warehouse') }}</dt><dd>{{ $order->warehouse->code }} · {{ $order->warehouse->name }}</dd>
        <dt>{{ __('Order date') }}</dt><dd>{{ $order->order_date->format('Y-m-d') }}</dd>
        @if ($order->notes)<dt>{{ __('Notes') }}</dt><dd>{{ $order->notes }}</dd>@endif
        @if ($order->invoice && auth()->user()->can('invoice.view_customer'))<dt>{{ __('Invoice') }}</dt><dd><a href="{{ route('invoices.show', $order->invoice) }}">{{ $order->invoice->number }}</a></dd>@endif
    </dl>
</div>

<div class="card scroll"><table>
    <thead><tr><th>{{ __('Product') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Line total') }}</th></tr></thead>
    <tbody>
    @foreach ($order->lines as $l)
        <tr>
            <td>{{ $l->product->sku }} · {{ $l->product->name }}</td>
            <td class="num">{{ rtrim(rtrim($l->quantity, '0'), '.') }}</td>
            <td class="num">{{ number_format($l->unit_price, 2) }}</td>
            <td class="num">{{ number_format($l->line_total, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="3" class="num">{{ __('Total') }}</td><td class="num">{{ number_format($order->total, 2) }}</td></tr></tfoot>
</table></div>
<p><a href="{{ route('sales.index') }}">{{ __('← Back to sales orders') }}</a></p>
@endsection
