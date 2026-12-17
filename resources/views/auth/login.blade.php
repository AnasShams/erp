@extends('layouts.app')
@section('title', 'Sign in')
@section('authflash', '1')
@section('content')
<div class="auth">
    <aside class="auth-side">
        <div class="brand"><span class="logo">{{ \Illuminate\Support\Str::substr(config('erp.brand'), 0, 1) }}</span>{{ config('erp.brand') }}</div>
        <div>
            <h2>Your books, stock and sales in one place.</h2>
            <ul>
                <li>Sales and purchase orders that update stock and accounts for you</li>
                <li>VAT, tax invoices with QR code, and credit notes</li>
                <li>Reports, period closing and bank reconciliation</li>
                <li>Your accountant can work in your books with your permission</li>
            </ul>
        </div>
        <p class="muted" style="margin:0">&copy; {{ date('Y') }} {{ config('erp.brand') }}</p>
    </aside>
    <main class="auth-main">
        <div class="login">
            @include('partials.flash')
            <h1>Sign in</h1>
            <p class="tagline">Use the email and password for your account.</p>
            <form method="POST" action="{{ route('login') }}">
                @csrf
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                @error('email')<div class="err" role="alert">{{ $message }}</div>@enderror
                <label for="password">Password</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
                <label><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
                <p><button class="btn" type="submit">Sign in</button></p>
            </form>
            <p class="muted"><a href="{{ route('password.request') }}">Forgot your password?</a> &middot; <a href="{{ route('register') }}">Create an account</a></p>
        </div>
    </main>
</div>
@endsection
