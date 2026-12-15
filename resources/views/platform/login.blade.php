@extends('platform.layout')
@section('title', 'Platform sign in')
@section('content')
<div class="login card">
    <h1>Platform sign in</h1>
    <form method="POST" action="{{ route('platform.login.post') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        <label for="password">Password</label>
        <input id="password" type="password" name="password" required>
        <p><button class="btn" type="submit">Continue</button></p>
    </form>
</div>
@endsection
