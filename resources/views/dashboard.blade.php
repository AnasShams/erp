@extends('layouts.app')
@section('title', __('Dashboard'))
@section('content')
<h1>{{ __('Dashboard') }}</h1>
@if (($einvoiceOpen ?? 0) > 0 && auth()->user()->can('user.manage'))
    <div class="flash {{ $einvoiceLate > 0 ? 'error' : '' }}">{{ __(':count e-invoice(s) not yet accepted by ZATCA.', ['count' => $einvoiceOpen]) }}@if ($einvoiceLate > 0) {{ __(':late of them have waited more than 20 hours (the limit is 24).', ['late' => $einvoiceLate]) }}@endif <a href="{{ route('einvoice.show') }}">{{ __('Open E-invoicing') }}</a></div>
@endif
<div class="grid">
    <div class="stat"><div class="n">{{ $productCount }}</div><div class="l">{{ __('Products') }}</div></div>
    <div class="stat"><div class="n">{{ $partnerCount }}</div><div class="l">{{ __('Customers & suppliers') }}</div></div>
    <div class="stat"><div class="n">{{ $openSales }}</div><div class="l">{{ __('Open sales orders') }}</div></div>
    <div class="stat"><div class="n">{{ $openPurchases }}</div><div class="l">{{ __('Open purchase orders') }}</div></div>
    @can('invoice.view_customer')<div class="stat"><div class="n">{{ number_format($receivable, 2) }}</div><div class="l">{{ __('Customers owe us') }}</div></div>@endcan
    @can('invoice.view_vendor')<div class="stat"><div class="n">{{ number_format($payable, 2) }}</div><div class="l">{{ __('We owe suppliers') }}</div></div>@endcan
</div>
@if ($chart['series'])
<div class="card">
    <div class="bar">
        <h2 style="margin:0">{{ __('Sales and purchases') }} <span class="muted" style="font-weight:400">{{ __('(before VAT)') }}</span></h2>
        <form method="GET" class="filters" style="margin:0">
            <label for="months" class="muted" style="margin:0">{{ __('Period') }}</label>
            <select id="months" name="months" onchange="this.form.submit()">
                @foreach ([3, 6, 12] as $m)<option value="{{ $m }}" @selected($months === $m)>{{ __('Last :n months', ['n' => $m]) }}</option>@endforeach
            </select>
            <noscript><button class="btn ghost sm">{{ __('Show') }}</button></noscript>
        </form>
    </div>
    @include('partials.bar-chart', ['labels' => $chart['labels'], 'series' => $chart['series']])
    @if (collect($chart['series'])->flatMap(fn ($s) => $s['values'])->sum() <= 0)<p class="muted" style="margin:8px 0 0">{{ __('No invoices or bills in this period yet. Bars appear as soon as there are.') }}</p>@endif
</div>
@endif
<div class="cols">
    <div class="card">
        <h2>{{ __('Low stock') }}</h2>
        @forelse ($lowStock as $p)
            <div class="list-row"><span>{{ $p->sku }} <span class="muted">{{ $p->name }}</span></span><span><span class="low">{{ rtrim(rtrim(number_format((float) $p->on_hand, 3), '0'), '.') ?: '0' }}</span> <span class="muted">{{ __('reorder at :reorder_level', ['reorder_level' => rtrim(rtrim($p->reorder_level, '0'), '.')]) }}</span></span></div>
        @empty
            <div class="muted">{{ __('Nothing is below its reorder level.') }}</div>
        @endforelse
    </div>
    @if (auth()->user()->can('sales.view'))
    <div class="card">
        <h2>{{ __('Recent sales orders') }}</h2>
        @forelse ($recentSales as $o)
            <div class="list-row"><span><a href="{{ route('sales.show', $o) }}">{{ $o->number }}</a> <span class="muted">{{ $o->partner->name }}</span></span><span>{{ number_format($o->total, 2) }} @include('partials.status', ['status' => $o->status])</span></div>
        @empty
            <div class="muted">{{ __('No orders yet. They appear here as soon as you create one.') }}</div>
        @endforelse
    </div>
    @endif
    @if (auth()->user()->can('purchase.view'))
    <div class="card">
        <h2>{{ __('Recent purchase orders') }}</h2>
        @forelse ($recentPurchases as $o)
            <div class="list-row"><span><a href="{{ route('purchases.show', $o) }}">{{ $o->number }}</a> <span class="muted">{{ $o->partner->name }}</span></span><span>{{ number_format($o->total, 2) }} @include('partials.status', ['status' => $o->status])</span></div>
        @empty
            <div class="muted">{{ __('No orders yet. They appear here as soon as you create one.') }}</div>
        @endforelse
    </div>
    @endif
</div>
@endsection
