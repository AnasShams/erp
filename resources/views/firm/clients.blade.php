@extends('layouts.app')
@section('title', 'Clients')
@section('content')
<div class="bar"><h1>Clients</h1><span class="muted">{{ $used }} of {{ $limit ?? 'unlimited' }} used</span></div>
<form class="filters" method="GET"><input name="q" value="{{ request('q') }}" placeholder="Search clients"><button class="btn ghost sm">Search</button></form>
<div class="card scroll"><table>
    <thead><tr><th>Client</th><th>Allowed</th><th>Mode</th><th>Ends</th><th></th></tr></thead>
    <tbody>
    @forelse ($grants as $g)
        <tr>
            <td>{{ $g->client->name }}</td>
            <td>{{ collect($g->templates)->map(fn ($t) => config("erp.access_templates.$t.0"))->implode(', ') }}</td>
            <td>{{ $g->read_only ? 'Look only' : 'Can change' }}</td>
            <td>{{ $g->expires_at?->format('Y-m-d') ?? '—' }}</td>
            <td><form method="POST" action="{{ route('clients.open', $g) }}">@csrf<button class="btn sm">Open</button></form></td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No clients yet. Ask a client for their connection code below.</td></tr>
    @endforelse
    </tbody>
</table></div>

@can('user.manage')
@if ($allGrants->isNotEmpty())
<h2>Who may open each client</h2>
@foreach ($allGrants as $g)
<form class="card form" method="POST" action="{{ route('clients.staff', $g) }}">@csrf @method('PUT')
    <fieldset><legend>{{ $g->client->name }}</legend>
        @foreach ($staff as $u)<label><input type="checkbox" name="users[]" value="{{ $u->id }}" @checked(in_array($u->id, $g->assigned_user_ids ?? []))> {{ $u->name }}</label>@endforeach
        <p class="muted">Nobody ticked means everyone in the firm with the right to open clients.</p></fieldset>
    <p class="actions"><button class="btn sm" type="submit">Save</button></p>
</form>
@endforeach
@endif
@endcan
@if ($requests->isNotEmpty())
<h2>Waiting for approval</h2>
<div class="card"><ul>@foreach ($requests as $r)<li>{{ $r->client->name }} (asked {{ $r->created_at->format('Y-m-d') }})</li>@endforeach</ul></div>
@endif

@can('user.manage')
<form class="card form" method="POST" action="{{ route('clients.request') }}">
    @csrf
    <h2>Ask a client for access</h2>
    <label>Their connection code (shown to their administrator under Accountant access)</label>
    <input name="code" value="{{ old('code') }}" required>
    @error('code')<div class="err">{{ $message }}</div>@enderror
    <label>Note (optional)</label><input name="message" value="{{ old('message') }}">
    <p class="actions"><button class="btn" type="submit">Send request</button></p>
</form>
@endcan
@endsection
