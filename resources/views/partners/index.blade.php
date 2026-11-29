@extends('layouts.app')
@section('title', 'Partners')
@section('content')
<div class="bar"><h1>Customers & suppliers</h1>@can('partner.manage')<a class="btn" href="{{ route('partners.create') }}">New partner</a>@endcan</div>
<form class="filters" method="GET">
    <input name="q" value="{{ request('q') }}" placeholder="Search name">
    <select name="type" onchange="this.form.submit()">
        <option value="">All types</option>
        @foreach (['customer', 'supplier', 'both'] as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ ucfirst($t) }}</option>@endforeach
    </select>
    <button class="btn ghost" type="submit">Filter</button>
</form>
<div class="card scroll"><table>
    <thead><tr><th>Name</th><th>Type</th><th>Email</th><th>Phone</th><th>Active</th><th></th></tr></thead>
    <tbody>
    @forelse ($partners as $p)
        <tr>
            <td>{{ $p->name }}</td><td>{{ ucfirst($p->type) }}</td><td>{{ $p->email }}</td><td>{{ $p->phone }}</td>
            <td>{{ $p->is_active ? 'Yes' : 'No' }}</td>
            <td class="actions">
                @can('partner.manage')
                <a class="btn ghost sm" href="{{ route('partners.edit', $p) }}">Edit</a>
                <form method="POST" action="{{ route('partners.destroy', $p) }}" onsubmit="return confirm('Delete this partner?')">@csrf @method('DELETE')<button class="btn danger sm">Delete</button></form>
                @endcan
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No partners found.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $partners->links() }}
@endsection
