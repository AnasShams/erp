@extends('layouts.app')
@section('title', 'Adjust stock')
@section('content')
<h1>Adjust stock</h1>
<form class="card form" method="POST" action="{{ route('stock.adjust.store') }}">
    @csrf
    <label>Product</label>
    <select name="product_id" required>
        @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->sku }} · {{ $p->name }} (on hand {{ rtrim(rtrim(number_format((float) $p->on_hand, 3, '.', ''), '0'), '.') ?: '0' }})</option>@endforeach
    </select>
    <label>Warehouse</label>
    <select name="warehouse_id" required>
        @foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->code }} · {{ $w->name }}</option>@endforeach
    </select>
    <label>Quantity change <span class="muted">(use a minus sign to remove stock)</span></label>
    <input type="number" step="0.001" name="quantity" value="{{ old('quantity') }}" required>
    @error('quantity')<div class="err">{{ $message }}</div>@enderror
    <label>Reason</label><input name="note" value="{{ old('note') }}" placeholder="Stock count, damaged goods..." required>
    @error('note')<div class="err">{{ $message }}</div>@enderror
    <p class="muted">The adjustment is valued at the product's current average cost and posted to the Inventory Adjustments account.</p>
    <p class="actions"><button class="btn" type="submit">Post adjustment</button><a class="btn ghost" href="{{ route('stock.index') }}">Cancel</a></p>
</form>
@endsection
