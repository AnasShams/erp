@extends('layouts.app')
@section('title', __('Users'))
@section('content')
<div class="bar"><h1>{{ __('Users') }}</h1><span><a class="btn" href="{{ route('invitations.index') }}">{{ __('Invite by email') }}</a> <a class="btn ghost" href="{{ route('users.create') }}">{{ __('New user') }}</a></span></div>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Email') }}</th><th>{{ __('Role') }}</th><th>{{ __('Active') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $u)
        <tr>
            <td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ __(config('erp.roles.' . $u->role)) }}</td>
            <td>{{ $u->is_active ? __('Yes') : 'No' }}</td>
            <td><a class="btn ghost sm" href="{{ route('users.edit', $u) }}">{{ __('Edit') }}</a></td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endsection
