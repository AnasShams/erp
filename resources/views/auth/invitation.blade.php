@extends('layouts.app')
@section('title', 'Invitation')
@section('content')
<div class="login card">
    <h1>Join {{ $invitation->organization->name }}</h1>
    <p class="muted">Invitation for {{ $invitation->email }} as {{ config('erp.roles.'.$invitation->role_key) }}.</p>
    @if ($mode === 'sign-in')
        <p>This email already has an account. Sign in with it to accept.</p>
        <p><a class="btn" href="{{ route('login') }}">Sign in</a></p>
    @else
        <form method="POST" action="{{ route('invitations.accept', $token) }}">
            @csrf
            @if ($mode === 'new')
                <label for="name">Your name</label>
                <input id="name" name="name" value="{{ old('name') }}" required autofocus>
                @error('name')<div class="err">{{ $message }}</div>@enderror
                <label for="password">Choose a password (at least 10 characters)</label>
                <input id="password" type="password" name="password" required minlength="10">
                @error('password')<div class="err">{{ $message }}</div>@enderror
                <label for="password_confirmation">Repeat it</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required>
            @endif
            <p><button class="btn" type="submit">{{ $mode === 'new' ? 'Create my account and join' : 'Join' }}</button></p>
        </form>
    @endif
</div>
@endsection
