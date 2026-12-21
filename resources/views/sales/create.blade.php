@extends('layouts.app')
@section('title', __('New sales order'))
@section('content')
<h1>{{ __('New sales order') }}</h1>
@include('partials.order-form', [
    'action' => route('sales.store'), 'priceField' => 'unit_price', 'priceSource' => 'sale_price', 'partnerLabel' => 'Customer',
])
@endsection
