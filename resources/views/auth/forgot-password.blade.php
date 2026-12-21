@extends('layouts.app')
@section('title', __('Reset password'))
@section('content')
<div class="login card">
    <h1>{{ __('Reset password') }}</h1>
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <label for="email">{{ __('Email') }}</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        <p><button class="btn" type="submit">{{ __('Email me a reset link') }}</button></p>
    </form>
    <p class="muted"><a href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
</div>
@endsection
