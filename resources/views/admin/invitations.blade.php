@extends('layouts.app')
@section('title', 'Invitations')
@section('content')
<div class="bar"><h1>Invitations</h1><a class="btn ghost" href="{{ route('users.index') }}">Users</a></div>
<form class="card form" method="POST" action="{{ route('invitations.store') }}">
    @csrf
    <label>Email</label><input type="email" name="email" value="{{ old('email') }}" required>
    @error('email')<div class="err">{{ $message }}</div>@enderror
    <label>Role</label>
    <select name="role">@foreach ($roles as $key => $label)<option value="{{ $key }}" @selected(old('role') === $key)>{{ $label }}</option>@endforeach</select>
    <label>Companies they may open</label>
    @foreach ($companies as $c)<label><input type="checkbox" name="companies[]" value="{{ $c->id }}" @checked(in_array($c->id, old('companies', [])))> {{ $c->name }}</label>@endforeach
    @error('companies')<div class="err">{{ $message }}</div>@enderror
    <p class="actions"><button class="btn" type="submit">Send invitation</button></p>
</form>
<div class="card scroll"><table>
    <thead><tr><th>Email</th><th>Role</th><th>Status</th><th>Expires</th><th></th></tr></thead>
    <tbody>
    @forelse ($invitations as $i)
        <tr>
            <td>{{ $i->email }}</td><td>{{ config('erp.roles.'.$i->role_key) }}</td><td>{{ ucfirst($i->status()) }}</td><td>{{ $i->expires_at->format('Y-m-d') }}</td>
            <td>
                @if ($i->status() === 'pending' || $i->status() === 'expired')
                    <form method="POST" action="{{ route('invitations.resend', $i) }}" style="display:inline">@csrf<button class="btn ghost sm">Resend</button></form>
                    <form method="POST" action="{{ route('invitations.revoke', $i) }}" style="display:inline">@csrf<button class="btn ghost sm">Revoke</button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No invitations yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
@endsection
