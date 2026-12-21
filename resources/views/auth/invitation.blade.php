@extends('layouts.app')
@section('title', __('Invitation'))
@section('content')
<div class="login card">
    <h1>{{ __('Join :name', ['name' => $invitation->organization->name]) }}</h1>
    <p class="muted">{{ __('Invitation for :email as :role_key.', ['email' => $invitation->email, 'role_key' => __(config('erp.roles.' . $invitation->role_key))]) }}</p>
    @if ($mode === 'sign-in')
        <p>{{ __('This email already has an account. Sign in with it to accept.') }}</p>
        <p><a class="btn" href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
    @else
        <form method="POST" action="{{ route('invitations.accept', $token) }}">
            @csrf
            @if ($mode === 'new')
                <label for="name">{{ __('Your name') }}</label>
                <input id="name" name="name" value="{{ old('name') }}" required autofocus>
                @error('name')<div class="err">{{ $message }}</div>@enderror
                <label for="password">{{ __('Choose a password (at least 10 characters)') }}</label>
                <input id="password" type="password" name="password" required minlength="10">
                @error('password')<div class="err">{{ $message }}</div>@enderror
                <label for="password_confirmation">{{ __('Repeat it') }}</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required>
            @endif
            <p><button class="btn" type="submit">{{ $mode === 'new' ? __('Create my account and join') : __('Join') }}</button></p>
        </form>
    @endif
</div>
@endsection
