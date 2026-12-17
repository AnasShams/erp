<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · Platform</title>
    <link rel="stylesheet" href="{{ asset('css/erp.css') }}">
</head>
<body>
<div class="shell">
    @auth('platform')
    <aside class="sidebar">
        <div class="brand"><span class="logo">P</span>Platform</div>
        <a href="{{ route('platform.organizations') }}" class="{{ request()->routeIs('platform.organization*') ? 'active' : '' }}">Organisations</a>
        <a href="{{ route('platform.plans') }}" class="{{ request()->routeIs('platform.plans') ? 'active' : '' }}">Plans</a>
        <a href="{{ route('platform.users') }}" class="{{ request()->routeIs('platform.users') ? 'active' : '' }}">Users</a>
        <a href="{{ route('platform.audit') }}" class="{{ request()->routeIs('platform.audit') ? 'active' : '' }}">Audit log</a>
        <div class="who">{{ auth('platform')->user()->name }} ({{ auth('platform')->user()->role }})
            <form method="POST" action="{{ route('platform.logout') }}">@csrf<button class="btn ghost sm">Sign out</button></form>
        </div>
    </aside>
    @endauth
    <main class="content">
        @if (session('success'))<div class="flash success">{{ session('success') }}</div>@endif
        @yield('content')
    </main>
</div>
</body>
</html>
