@extends('layouts.app')
@section('title', __('Invitations'))
@section('content')
<div class="bar"><h1>{{ __('Invitations') }}</h1><a class="btn ghost" href="{{ route('users.index') }}">{{ __('Users') }}</a></div>
<form class="card form" method="POST" action="{{ route('invitations.store') }}">
    @csrf
    <label>{{ __('Email') }}</label><input type="email" name="email" value="{{ old('email') }}" required>
    @error('email')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('Role') }}</label>
    <select name="role">@foreach ($roles as $key => $label)<option value="{{ $key }}" @selected(old('role') === $key)>{{ $label }}</option>@endforeach</select>
    <label>{{ __('Companies they may open') }}</label>
    @foreach ($companies as $c)<label><input type="checkbox" name="companies[]" value="{{ $c->id }}" @checked(in_array($c->id, old('companies', [])))> {{ $c->name }}</label>@endforeach
    @error('companies')<div class="err">{{ $message }}</div>@enderror
    <p class="actions"><button class="btn" type="submit">{{ __('Send invitation') }}</button></p>
</form>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Email') }}</th><th>{{ __('Role') }}</th><th>{{ __('Status') }}</th><th>{{ __('Expires') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($invitations as $i)
        <tr>
            <td>{{ $i->email }}</td><td>{{ __(config('erp.roles.' . $i->role_key)) }}</td><td>{{ __(ucfirst($i->status())) }}</td><td>{{ $i->expires_at->format('Y-m-d') }}</td>
            <td>
                @if ($i->status() === 'pending' || $i->status() === 'expired')
                    <form method="POST" action="{{ route('invitations.resend', $i) }}" style="display:inline">@csrf<button class="btn ghost sm">{{ __('Resend') }}</button></form>
                    <form method="POST" action="{{ route('invitations.revoke', $i) }}" style="display:inline">@csrf<button class="btn ghost sm">{{ __('Revoke') }}</button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">{{ __('No invitations yet.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection
