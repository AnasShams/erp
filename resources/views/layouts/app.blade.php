<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Support\Locale::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('erp.brand')) · {{ config('erp.brand') }}</title>
    <link rel="stylesheet" href="{{ asset('css/erp.css') }}">
</head>
<body>
@auth
    @php
        $nav = [
            ['dashboard', 'Dashboard', 'dashboard', null],
            ['partners.index', 'Customers & suppliers', 'partners.*', 'partner.view'],
            ['products.index', 'Products', 'products.*', 'product.view'],
            ['stock.index', 'Stock ledger', 'stock.*', 'stock.view', 'module.inventory'],
            ['sales.index', 'Sales orders', 'sales.*', 'sales.view', 'module.sales'],
            ['purchases.index', 'Purchase orders', 'purchases.*', 'purchase.view', 'module.purchases'],
            ['invoices.index', 'Invoices & bills', 'invoices.*', ['invoice.view_customer', 'invoice.view_vendor']],
            ['accounting.accounts', 'Chart of accounts', 'accounting.accounts', 'accounting.view', 'module.accounting'],
            ['accounting.journal', 'Journal', 'accounting.journal*', 'accounting.view', 'module.accounting'],
            ['accounting.trial', 'Trial balance', 'accounting.trial', 'accounting.view', 'module.accounting'],
            ['accounting.bank', 'Bank reconciliation', 'accounting.bank', 'bank.reconcile', 'module.accounting'],
            ['accounting.periods', 'Close periods', 'accounting.periods', 'period.close', 'module.accounting'],
            ['accounting.pl', 'Profit and loss', 'accounting.pl', 'accounting.view', 'module.accounting'],
            ['accounting.bs', 'Balance sheet', 'accounting.bs', 'accounting.view', 'module.accounting'],
            ['accounting.ageing', 'Receivables ageing', 'accounting.ageing', 'invoice.view_customer', 'module.accounting'],
            ['accounting.vat', 'VAT report', 'accounting.vat', 'accounting.view', 'module.accounting'],
            ['companies.index', 'Companies', 'companies.*', 'user.manage'],
            ['einvoice.show', 'E-invoicing', 'einvoice.*', 'user.manage'],
            ['users.index', 'Users', 'users.*', 'user.manage'],
            ['subscription.show', 'Plan & usage', 'subscription.*', 'user.manage'],
            ['access.index', 'Accountant access', 'access.*', 'user.manage'],
            ['support.index', 'Support access', 'support.*', 'user.manage'],
            ['clients.index', 'Clients', 'clients.*', 'client.access', 'firm'],
            ['roles.index', 'Roles & permissions', 'roles.*', 'user.manage'],
            ['audit.index', 'Audit log', 'audit.*', 'audit.view'],
        ];
    @endphp
    <div class="shell">
        <aside class="sidebar">
            <div class="brand"><span class="logo">{{ \Illuminate\Support\Str::substr(config('erp.brand'), 0, 1) }}</span>{{ config('erp.brand') }}</div>
            <button type="button" class="menu-btn" id="menu-btn" aria-expanded="false" aria-controls="side-body">{{ __('Menu') }}</button>
            <div id="side-body">
            @if (isset($myOrganizations) && $myOrganizations->count() > 1)
                <a href="{{ route('organizations.index') }}">{{ __('Switch organisation') }}</a>
            @endif
            @isset($currentCompany)
                @if ($myCompanies->count() > 1)
                    <form method="POST" action="{{ route('company.switch') }}">
                        @csrf
                        <select name="company_id" aria-label="{{ __('Company') }}">
                            @foreach ($myCompanies as $c)<option value="{{ $c->id }}" @selected($c->id === $currentCompany->id)>{{ $c->name }}</option>@endforeach
                        </select>
                        <button type="submit">{{ __('Switch company') }}</button>
                    </form>
                @else
                    <div>{{ $currentCompany->name }}</div>
                @endif
            @endisset
            @php $lastGroup = null; $groupOf = fn ($r) => str_starts_with($r, 'accounting.') ? 'Accounting' : (in_array($r, ['companies.index', 'einvoice.show', 'users.index', 'subscription.show', 'access.index', 'support.index', 'clients.index', 'roles.index', 'audit.index']) ? 'Settings' : ($r === 'dashboard' ? '' : 'Trade')); @endphp
            @foreach ($nav as $item)
                @if ((! $item[3] || auth()->user()->canAny((array) $item[3])) && (! isset($item[4]) || ($item[4] === 'firm' ? ($orgType ?? '') === 'firm' && ! ($actingGrant ?? null) : \App\Support\Entitlements::can(auth()->user()->currentOrganizationId(), $item[4]))))
                    @if (($g = $groupOf($item[0])) !== $lastGroup && $g !== '')<div class="nav-head">{{ __($g) }}</div>@endif @php $lastGroup = $g; @endphp
                    <a href="{{ route($item[0]) }}" class="{{ request()->routeIs($item[2]) ? 'active' : '' }}">{{ __($item[1]) }}</a>
                @endif
            @endforeach
            <div class="who">
                {{ auth()->user()->name }}<br>{{ __(config('erp.roles.' . auth()->user()->role)) }}<br>
                @foreach (\App\Support\Locale::SUPPORTED as $code => $label)@if ($code !== app()->getLocale())<a href="{{ route('locale', $code) }}" hreflang="{{ $code }}">{{ $label }}</a><br>@endif @endforeach
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">{{ __('Sign out') }}</button></form>
            </div>
            </div>
        </aside>
        <main class="main">
            @if (! empty($supportGrant))
                <div class="flash">{{ __('Support view of') }} <strong>{{ $supportGrant->organization->name }}</strong>{{ __(', read-only, until :i. Every page you open is recorded for the customer.', ['i' => $supportGrant->expires_at->format('Y-m-d H:i')]) }}
                    <form method="POST" action="{{ route('support.exit') }}" style="display:inline">@csrf<button class="btn ghost sm">{{ __('Leave') }}</button></form></div>
            @endif
            @if (! empty($actingGrant))
                <div class="flash">{{ __('Working inside') }} <strong>{{ $actingGrant->client->name }}</strong> {{ __('for :name (:change). Everything you do here is recorded for the client.', ['name' => $actingGrant->firm->name, 'change' => __($actingGrant->read_only ? 'look only' : 'can change')]) }}
                    <form method="POST" action="{{ route('clients.leave') }}" style="display:inline">@csrf<button class="btn ghost sm">{{ __('Back to my firm') }}</button></form></div>
            @endif
            @isset($subscription)
                @if (($subscriptionAccess ?? 'full') === 'readonly')
                    <div class="flash error">{{ __('The trial or subscription ended on :d. You can look but not change anything. Contact us to continue.', ['d' => $subscription->ends_at->format('Y-m-d')]) }}</div>
                @elseif ($subscription->status === 'trialing' && $subscription->ends_at)
                    <div class="flash">{{ __('Free trial: :days days left (ends :d).', ['days' => max(0, (int) ceil(now()->floatDiffInDays($subscription->ends_at, false))), 'd' => $subscription->ends_at->format('Y-m-d')]) }}</div>
                @endif
            @endisset
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
    @if ($aiOn ?? false) @include('partials.ai-chat') @endif
@else
    @hasSection('authflash')@else<div style="max-width:420px;margin:6vh auto 0">@include('partials.flash')</div>@endif
    @yield('content')
    <p style="text-align:center">@foreach (\App\Support\Locale::SUPPORTED as $code => $label)@if ($code !== app()->getLocale())<a href="{{ route('locale', $code) }}" hreflang="{{ $code }}">{{ $label }}</a>@endif @endforeach</p>
@endauth
<script>document.getElementById('menu-btn')?.addEventListener('click',e=>{const s=e.currentTarget.closest('.sidebar');const o=s.classList.toggle('open');e.currentTarget.setAttribute('aria-expanded',o)})</script>
@stack('scripts')
</body>
</html>
