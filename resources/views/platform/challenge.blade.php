@extends('platform.layout')
@section('title', 'Enter your code')
@section('content')
<div class="login card">
    <h1>Enter your code</h1>
    <p class="muted">The 6-digit code from your authenticator app.</p>
    <form method="POST" action="{{ route('platform.challenge.post') }}">
        @csrf
        <input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
        @error('code')<div class="err">{{ $message }}</div>@enderror
        <p><button class="btn" type="submit">Sign in</button></p>
    </form>
</div>
@endsection
