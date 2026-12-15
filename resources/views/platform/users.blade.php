@extends('platform.layout')
@section('title', 'Users')
@section('content')
<div class="bar"><h1>Users</h1></div>
<form class="filters" method="GET"><input name="q" value="{{ request('q') }}" placeholder="Name or email"><button class="btn ghost sm">Search</button></form>
<div class="card scroll"><table>
    <thead><tr><th>Name</th><th>Email</th><th>Verified</th><th>Active</th><th>Organisations</th></tr></thead>
    <tbody>
    @forelse ($users as $u)
        <tr>
            <td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->email_verified_at ? 'Yes' : 'No' }}</td><td>{{ $u->is_active ? 'Yes' : 'No' }}</td>
            <td>@foreach ($u->memberships as $m)<div><a href="{{ route('platform.organization', $m->organization_id) }}">{{ $m->organization->name }}</a> ({{ $m->role->name }})</div>@endforeach</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No users.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $users->links() }}
@endsection
