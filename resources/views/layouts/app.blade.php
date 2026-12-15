<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ERP') · Practice ERP</title>
    <link rel="stylesheet" href="{{ asset('css/erp.css') }}">
</head>
<body>
@auth
    @php
        $nav = [
            ['dashboard', 'Dashboard', 'dashboard', null],
            ['partners.index', 'Customers & suppliers', 'partners.*', 'partner.view'],
            ['products.index', 'Products', 'products.*', 'product.view'],
            ['stock.index', 'Stock ledger', 'stock.*', 'stock.view'],
            ['sales.index', 'Sales orders', 'sales.*', 'sales.view'],
            ['purchases.index', 'Purchase orders', 'purchases.*', 'purchase.view'],
            ['invoices.index', 'Invoices & bills', 'invoices.*', ['invoice.view_customer', 'invoice.view_vendor']],
            ['accounting.accounts', 'Chart of accounts', 'accounting.accounts', 'accounting.view'],
            ['accounting.journal', 'Journal', 'accounting.journal*', 'accounting.view'],
            ['accounting.trial', 'Trial balance', 'accounting.trial', 'accounting.view'],
            ['companies.index', 'Companies', 'companies.*', 'user.manage'],
            ['users.index', 'Users', 'users.*', 'user.manage'],
            ['roles.index', 'Roles & permissions', 'roles.*', 'user.manage'],
            ['audit.index', 'Audit log', 'audit.*', 'audit.view'],
        ];
    @endphp
    <div class="shell">
        <aside class="sidebar">
            <div class="brand">Practice ERP</div>
            @if (isset($myOrganizations) && $myOrganizations->count() > 1)
                <a href="{{ route('organizations.index') }}">Switch organisation</a>
            @endif
            @isset($currentCompany)
                @if ($myCompanies->count() > 1)
                    <form method="POST" action="{{ route('company.switch') }}">
                        @csrf
                        <select name="company_id" aria-label="Company">
                            @foreach ($myCompanies as $c)<option value="{{ $c->id }}" @selected($c->id === $currentCompany->id)>{{ $c->name }}</option>@endforeach
                        </select>
                        <button type="submit">Switch company</button>
                    </form>
                @else
                    <div>{{ $currentCompany->name }}</div>
                @endif
            @endisset
            @foreach ($nav as $item)
                @if (! $item[3] || auth()->user()->canAny((array) $item[3]))
                    <a href="{{ route($item[0]) }}" class="{{ request()->routeIs($item[2]) ? 'active' : '' }}">{{ $item[1] }}</a>
                @endif
            @endforeach
            <div class="who">
                {{ auth()->user()->name }}<br>{{ config('erp.roles.' . auth()->user()->role) }}<br>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
            </div>
        </aside>
        <main class="main">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
@else
    @yield('content')
@endauth
@stack('scripts')
</body>
</html>
