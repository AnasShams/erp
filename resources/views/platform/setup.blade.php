@extends('platform.layout')
@section('title', 'Set up two-step sign-in')
@section('content')
<div class="login card">
    <h1>Set up two-step sign-in</h1>
    <p>Platform accounts need an authenticator app (Google Authenticator, 1Password, Authy...). Add a new account and enter this key by hand:</p>
    <p><code style="font-size:1.1em;word-break:break-all">{{ $secret }}</code></p>
    <p class="muted">Time-based, 6 digits. Or paste this address where the app accepts a setup link:<br><code style="word-break:break-all">{{ $uri }}</code></p>
    <form method="POST" action="{{ route('platform.setup.post') }}">
        @csrf
        <label for="code">Code shown by the app</label>
        <input id="code" name="code" inputmode="numeric" maxlength="6" required>
        @error('code')<div class="err">{{ $message }}</div>@enderror
        <p><button class="btn" type="submit">Confirm and sign in</button></p>
    </form>
</div>
@endsection
