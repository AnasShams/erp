@extends('layouts.app')
@section('title', 'Create an account')
@section('content')
<div class="login card">
    <h1>Create your account</h1>
    <form method="POST" action="{{ route('register') }}">
        @csrf
        <label for="name">Your name</label>
        <input id="name" name="name" value="{{ old('name') }}" required autofocus>
        @error('name')<div class="err">{{ $message }}</div>@enderror
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        <label for="password">Password (at least 10 characters)</label>
        <input id="password" type="password" name="password" required minlength="10">
        @error('password')<div class="err">{{ $message }}</div>@enderror
        <label for="password_confirmation">Repeat the password</label>
        <input id="password_confirmation" type="password" name="password_confirmation" required>
        <label for="organization">Organisation name</label>
        <input id="organization" name="organization" value="{{ old('organization') }}" required>
        @error('organization')<div class="err">{{ $message }}</div>@enderror
        <label for="company">First company</label>
        <input id="company" name="company" value="{{ old('company') }}" required>
        @error('company')<div class="err">{{ $message }}</div>@enderror
        <label><input type="checkbox" name="is_firm" value="1" @checked(old('is_firm'))> We are an accounting firm that manages other businesses' books</label>
        <p><button class="btn" type="submit">Create account</button></p>
    </form>
    <p class="muted"><a href="{{ route('login') }}">Already have an account? Sign in</a></p>
</div>
@endsection
