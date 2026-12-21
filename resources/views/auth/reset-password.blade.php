@extends('layouts.app')
@section('title', __('Choose a new password'))
@section('content')
<div class="login card">
    <h1>{{ __('Choose a new password') }}</h1>
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">{{ __('Email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        <label for="password">{{ __('New password (at least 10 characters)') }}</label>
        <input id="password" type="password" name="password" required minlength="10" autofocus>
        @error('password')<div class="err">{{ $message }}</div>@enderror
        <label for="password_confirmation">{{ __('Repeat it') }}</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required>
        <p><button class="btn" type="submit">{{ __('Change password') }}</button></p>
    </form>
</div>
@endsection
