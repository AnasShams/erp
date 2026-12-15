@extends('layouts.app')
@section('title', $user->exists ? 'Edit user' : 'New user')
@section('content')
<h1>{{ $user->exists ? 'Edit user' : 'New user' }}</h1>
<form class="card form" method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
    @csrf
    @if ($user->exists) @method('PUT') @endif
    <label>Name</label><input name="name" value="{{ old('name', $user->name) }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <label>Email</label><input type="email" name="email" value="{{ old('email', $user->email) }}" required>
    @error('email')<div class="err">{{ $message }}</div>@enderror
    <label>Role</label>
    @if ($user->id === auth()->id() && $user->role !== 'owner')
        <div>{{ config('erp.roles.'.$user->role) }} <span class="muted">(your own role cannot be changed)</span></div>
    @elseif ($user->role === 'owner')
        <div>Owner <span class="muted">(given at signup, cannot be changed)</span></div>
    @else
    <select name="role">
        @foreach (collect(config('erp.roles'))->except('owner') as $key => $label)<option value="{{ $key }}" @selected(old('role', $user->role) === $key)>{{ $label }}</option>@endforeach
    </select>
    @endif
    <label>Password {{ $user->exists ? '(leave empty to keep the current one)' : '' }}</label>
    <input type="password" name="password" {{ $user->exists ? '' : 'required' }}>
    @error('password')<div class="err">{{ $message }}</div>@enderror
    @if ($user->id === auth()->id())
    <p class="muted">This is you: your own role and active status cannot be changed here.</p>
    @else
    <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> Active</label>
    @endif
    <p class="actions"><button class="btn" type="submit">Save</button><a class="btn ghost" href="{{ route('users.index') }}">Cancel</a></p>
</form>
@endsection
