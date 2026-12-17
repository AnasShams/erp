@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="login card">
    <div class="brand-mark"><span class="logo">{{ \Illuminate\Support\Str::substr(config('erp.brand'), 0, 1) }}</span></div>
    <h1>{{ config('erp.brand') }}</h1>
    <p class="tagline">Sales, purchasing, stock and accounting in one place.</p>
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
    <p class="muted"><a href="{{ route('password.request') }}">Forgot your password?</a> · <a href="{{ route('register') }}">Create an account</a></p>
</div>
@endsection
