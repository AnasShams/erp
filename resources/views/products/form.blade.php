@extends('layouts.app')
@section('title', $product->exists ? 'Edit product' : 'New product')
@section('content')
<h1>{{ $product->exists ? __('Edit product') : __('New product') }}</h1>
<form class="card form" method="POST" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
    @csrf
    @if ($product->exists) @method('PUT') @endif
    <div class="row">
        <div><label>{{ __('SKU') }}</label><input name="sku" value="{{ old('sku', $product->sku) }}" required>@error('sku')<div class="err">{{ $message }}</div>@enderror</div>
        <div><label>{{ __('Unit') }}</label><input name="unit" value="{{ old('unit', $product->unit) }}" required></div>
    </div>
    <label>{{ __('Name') }}</label><input name="name" value="{{ old('name', $product->name) }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <div class="row">
        <div><label>{{ __('Sale price') }}</label><input type="number" step="0.01" min="0" name="sale_price" value="{{ old('sale_price', $product->sale_price ?? 0) }}" required></div>
        <div><label>{{ __('Reorder level') }}</label><input type="number" step="0.001" min="0" name="reorder_level" value="{{ old('reorder_level', $product->reorder_level ?? 0) }}" required></div>
    </div>
    <label>{{ __('VAT') }}</label>
    <select name="tax_category">@foreach (['standard' => 'Standard rate (the company rate)', 'zero' => 'Zero-rated (0%, still reported)', 'exempt' => 'Exempt (no VAT)'] as $k => $label)<option value="{{ $k }}" @selected(old('tax_category', $product->tax_category ?? 'standard') === $k)>{{ __($label) }}</option>@endforeach</select>
    @error('tax_category')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('Cost price') }} <span class="muted">{{ __('(updated automatically when goods are received)') }}</span></label>
    <input type="number" step="0.0001" min="0" name="cost_price" value="{{ old('cost_price', $product->cost_price ?? 0) }}" @readonly($product->exists)>
    <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))> {{ __('Active') }}</label>
    <p class="actions"><button class="btn" type="submit">{{ __('Save') }}</button><a class="btn ghost" href="{{ route('products.index') }}">{{ __('Cancel') }}</a></p>
</form>
@endsection
