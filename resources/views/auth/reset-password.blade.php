@extends('layouts.app')
@section('title', 'Choose a new password')
@section('content')
<div class="login card">
    <h1>Choose a new password</h1>
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        <label for="password">New password (at least 10 characters)</label>
        <input id="password" type="password" name="password" required minlength="10" autofocus>
        @error('password')<div class="err">{{ $message }}</div>@enderror
        <label for="password_confirmation">Repeat it</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required>
        <p><button class="btn" type="submit">Change password</button></p>
    </form>
</div>
@endsection
