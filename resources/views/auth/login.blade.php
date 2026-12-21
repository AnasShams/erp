@extends('layouts.app')
@section('title', __('Sign in'))
@section('authflash', '1')
@section('content')
<div class="auth">
    <aside class="auth-side">
        <div class="brand"><span class="logo">{{ \Illuminate\Support\Str::substr(config('erp.brand'), 0, 1) }}</span>{{ config('erp.brand') }}</div>
        <div>
            <h2>{{ __('Your books, stock and sales in one place.') }}</h2>
            <ul>
                <li>{{ __('Sales and purchase orders that update stock and accounts for you') }}</li>
                <li>{{ __('VAT, tax invoices with QR code, and credit notes') }}</li>
                <li>{{ __('Reports, period closing and bank reconciliation') }}</li>
                <li>{{ __('Your accountant can work in your books with your permission') }}</li>
            </ul>
        </div>
        <p class="muted" style="margin:0">&copy; {{ date('Y') }} {{ config('erp.brand') }}</p>
    </aside>
    <main class="auth-main">
        <div class="login">
            @include('partials.flash')
            <h1>{{ __('Sign in') }}</h1>
            <p class="tagline">{{ __('Use the email and password for your account.') }}</p>
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <label for="email">{{ __('Email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                @error('email')<div class="err" role="alert">{{ $message }}</div>@enderror
                <label for="password">{{ __('Password') }}</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <label><input type="checkbox" name="remember" value="1"> {{ __('Keep me signed in on this device') }}</label>
                <p><button class="btn" type="submit">{{ __('Sign in') }}</button></p>
            </form>
            <p class="muted"><a href="{{ route('password.request') }}">{{ __('Forgot your password?') }}</a> &middot; <a href="{{ route('register') }}">{{ __('Create an account') }}</a></p>
        </div>
    </main>
</div>
@endsection
