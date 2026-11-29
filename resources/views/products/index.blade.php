@extends('layouts.app')
@section('title', 'Products')
@section('content')
<div class="bar">
    <h1>Products</h1>
    <div class="actions">
        @can('stock.adjust')<a class="btn ghost" href="{{ route('stock.adjust') }}">Adjust stock</a>@endcan
        @can('product.manage')<a class="btn" href="{{ route('products.create') }}">New product</a>@endcan
    </div>
</div>
<form class="filters" method="GET"><input name="q" value="{{ request('q') }}" placeholder="Search name or SKU"><button class="btn ghost" type="submit">Search</button></form>
<div class="card scroll"><table>
    <thead><tr><th>SKU</th><th>Name</th><th class="num">On hand</th><th class="num">Avg cost</th><th class="num">Sale price</th><th>Active</th><th></th></tr></thead>
    <tbody>
    @forelse ($products as $p)
        @php $onHand = (float) $p->on_hand; $low = $p->reorder_level > 0 && $onHand <= (float) $p->reorder_level; @endphp
        <tr>
            <td>{{ $p->sku }}</td><td>{{ $p->name }}</td>
            <td class="num {{ $low ? 'low' : '' }}">{{ rtrim(rtrim(number_format($onHand, 3, '.', ''), '0'), '.') ?: '0' }} {{ $p->unit }}</td>
            <td class="num">{{ number_format($p->cost_price, 2) }}</td>
            <td class="num">{{ number_format($p->sale_price, 2) }}</td>
            <td>{{ $p->is_active ? 'Yes' : 'No' }}</td>
            <td class="actions">
                @can('product.manage')
                <a class="btn ghost sm" href="{{ route('products.edit', $p) }}">Edit</a>
                <form method="POST" action="{{ route('products.destroy', $p) }}" onsubmit="return confirm('Delete this product?')">@csrf @method('DELETE')<button class="btn danger sm">Delete</button></form>
                @endcan
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="muted">No products found.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $products->links() }}
@endsection
