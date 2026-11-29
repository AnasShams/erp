@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="login card">
    <h1>Practice ERP</h1>
    <form method="POST" action="{{ route('login') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required>
        <label><input type="checkbox" name="remember" value="1"> Remember me</label>
        <p><button class="btn" type="submit">Sign in</button></p>
    </form>
    <p class="muted">Demo logins (password: <code>password</code>): admin@erp.test, sales@erp.test, purchasing@erp.test, warehouse@erp.test, accountant@erp.test</p>
</div>
@endsection
