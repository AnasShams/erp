@extends('layouts.app')
@section('title', 'Users')
@section('content')
<div class="bar"><h1>Users</h1><span><a class="btn" href="{{ route('invitations.index') }}">Invite by email</a> <a class="btn ghost" href="{{ route('users.create') }}">New user</a></span></div>
<div class="card scroll"><table>
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Active</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $u)
        <tr>
            <td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ config('erp.roles.' . $u->role) }}</td>
            <td>{{ $u->is_active ? 'Yes' : 'No' }}</td>
            <td><a class="btn ghost sm" href="{{ route('users.edit', $u) }}">Edit</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endsection
