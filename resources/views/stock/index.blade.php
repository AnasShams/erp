@extends('layouts.app')
@section('title', __('Stock ledger'))
@section('content')
<div class="bar"><h1>{{ __('Stock ledger') }}</h1>@can('stock.adjust')<a class="btn" href="{{ route('stock.adjust') }}">{{ __('Adjust stock') }}</a>@endcan</div>
<form class="filters" method="GET">
    <select name="product_id" onchange="this.form.submit()">
        <option value="">{{ __('All products') }}</option>
        @foreach ($products as $p)<option value="{{ $p->id }}" @selected(request('product_id') == $p->id)>{{ $p->sku }} · {{ $p->name }}</option>@endforeach
    </select>
</form>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Product') }}</th><th>{{ __('Warehouse') }}</th><th>{{ __('Type') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit cost') }}</th><th>{{ __('Source') }}</th><th>{{ __('By') }}</th></tr></thead>
    <tbody>
    @forelse ($moves as $m)
        <tr>
            <td>{{ $m->created_at->format('Y-m-d H:i') }}</td>
            <td>{{ $m->product->sku }}</td><td>{{ $m->warehouse->code }}</td><td>{{ __(ucfirst($m->type)) }}</td>
            <td class="num {{ $m->quantity < 0 ? 'low' : '' }}">{{ $m->quantity > 0 ? '+' : '' }}{{ rtrim(rtrim($m->quantity, '0'), '.') }}</td>
            <td class="num">{{ number_format($m->unit_cost, 2) }}</td>
            <td>{{ $m->note }}</td><td>{{ $m->user?->name }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">{{ __('No stock movements yet.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $moves->links() }}
@endsection
