@extends('layouts.app')
@section('title', __('Choose organisation'))
@section('content')
<div class="login card">
    <h1>{{ __('Choose an organisation') }}</h1>
    <form method="POST" action="{{ route('organizations.switch') }}">
        @csrf
        @foreach ($memberships as $m)
            <p><button class="btn" type="submit" name="organization_id" value="{{ $m->organization_id }}">{{ $m->organization->name }}</button></p>
        @endforeach
    </form>
</div>
@endsection
