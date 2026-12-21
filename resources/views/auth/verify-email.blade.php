@extends('layouts.app')
@section('title', __('Confirm your email'))
@section('content')
<div class="login card">
    <h1>{{ __('Confirm your email') }}</h1>
    <p>{{ __('We sent a link to') }} <strong>{{ auth()->user()->email }}</strong>{{ __('. Open it to start using the ERP.') }}</p>
    <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="btn" type="submit">{{ __('Send it again') }}</button></form>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn ghost" type="submit">{{ __('Sign out') }}</button></form>
</div>
@endsection
