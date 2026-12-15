@extends('platform.layout')
@section('title', 'Organisations')
@section('content')
<div class="bar"><h1>Organisations</h1></div>
<form class="filters" method="GET"><input name="q" value="{{ request('q') }}" placeholder="Search by name"><button class="btn ghost sm">Search</button></form>
<div class="card scroll"><table>
    <thead><tr><th>Name</th><th>Type</th><th>Status</th><th>Companies</th><th>People</th><th>Created</th></tr></thead>
    <tbody>
    @forelse ($orgs as $o)
        <tr>
            <td><a href="{{ route('platform.organization', $o) }}">{{ $o->name }}</a></td>
            <td>{{ ucfirst($o->type) }}</td><td>{{ ucfirst($o->status) }}</td><td>{{ $o->companies_count }}</td><td>{{ $o->memberships_count }}</td><td>{{ $o->created_at->format('Y-m-d') }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No organisations.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $orgs->links() }}
@endsection
