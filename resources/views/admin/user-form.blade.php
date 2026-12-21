@extends('layouts.app')
@section('title', $user->exists ? 'Edit user' : 'New user')
@section('content')
<h1>{{ $user->exists ? __('Edit user') : __('New user') }}</h1>
<form class="card form" method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
    @csrf
    @if ($user->exists) @method('PUT') @endif
    <label>{{ __('Name') }}</label><input name="name" value="{{ old('name', $user->name) }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('Email') }}</label><input type="email" name="email" value="{{ old('email', $user->email) }}" required>
    @error('email')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('Role') }}</label>
    @if ($user->id === auth()->id() && $user->role !== 'owner')
        <div>{{ __(config('erp.roles.' . $user->role)) }} <span class="muted">{{ __('(your own role cannot be changed)') }}</span></div>
    @elseif ($user->role === 'owner')
        <div>{{ __('Owner') }} <span class="muted">{{ __('(given at signup, cannot be changed)') }}</span></div>
    @else
    <select name="role">
        @foreach (collect(config('erp.roles'))->except('owner') as $key => $label)<option value="{{ $key }}" @selected(old('role', $user->role) === $key)>{{ __($label) }}</option>@endforeach
    </select>
    @endif
    <label>{{ __('Password :one', ['one' => $user->exists ? '(leave empty to keep the current one)' : '']) }}</label>
    <input type="password" name="password" {{ $user->exists ? '' : 'required' }}>
    @error('password')<div class="err">{{ $message }}</div>@enderror
    @if ($user->id === auth()->id())
    <p class="muted">{{ __('This is you: your own role and active status cannot be changed here.') }}</p>
    @else
    <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> {{ __('Active') }}</label>
    @endif
    <p class="actions"><button class="btn" type="submit">{{ __('Save') }}</button><a class="btn ghost" href="{{ route('users.index') }}">{{ __('Cancel') }}</a></p>
</form>
@endsection
