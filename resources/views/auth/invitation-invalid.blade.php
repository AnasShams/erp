@extends('layouts.app')
@section('title', 'Invitation')
@section('content')
<div class="login card">
    <h1>This invitation cannot be used</h1>
    <p>The link may have expired, been replaced by a newer one, or already been used. Ask the person who invited you to send it again.</p>
    <p><a href="{{ route('login') }}">Go to sign in</a></p>
</div>
@endsection
