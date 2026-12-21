@extends('layouts.app')
@section('title', __('New purchase order'))
@section('content')
<h1>{{ __('New purchase order') }}</h1>
@include('partials.order-form', [
    'action' => route('purchases.store'), 'priceField' => 'unit_cost', 'priceSource' => 'cost_price', 'partnerLabel' => 'Supplier',
])
@endsection
