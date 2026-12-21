@extends('layouts.app')
@section('title', __('Clients'))
@section('content')
<div class="bar"><h1>{{ __('Clients') }}</h1><span class="muted">{{ __(':used of :unlimited used', ['used' => $used, 'unlimited' => $limit ?? __('unlimited')]) }}</span></div>
<form class="filters" method="GET"><input name="q" value="{{ request('q') }}" placeholder="{{ __('Search clients') }}"><button class="btn ghost sm">{{ __('Search') }}</button></form>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Client') }}</th><th>{{ __('Allowed') }}</th><th>{{ __('Mode') }}</th><th>{{ __('Ends') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($grants as $g)
        <tr>
            <td>{{ $g->client->name }}</td>
            <td>{{ collect($g->templates)->map(fn ($t) => config("erp.access_templates.$t.0"))->implode(', ') }}</td>
            <td>{{ $g->read_only ? __('Look only') : __('Can change') }}</td>
            <td>{{ $g->expires_at?->format('Y-m-d') ?? '—' }}</td>
            <td><form method="POST" action="{{ route('clients.open', $g) }}">@csrf<button class="btn sm">{{ __('Open') }}</button></form></td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">{{ __('No clients yet. Ask a client for their connection code below.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>

@can('user.manage')
@if ($allGrants->isNotEmpty())
<h2>{{ __('Who may open each client') }}</h2>
@foreach ($allGrants as $g)
<form class="card form" method="POST" action="{{ route('clients.staff', $g) }}">@csrf @method('PUT')
    <fieldset><legend>{{ $g->client->name }}</legend>
        @foreach ($staff as $u)<label><input type="checkbox" name="users[]" value="{{ $u->id }}" @checked(in_array($u->id, $g->assigned_user_ids ?? []))> {{ $u->name }}</label>@endforeach
        <p class="muted">{{ __('Nobody ticked means everyone in the firm with the right to open clients.') }}</p></fieldset>
    <p class="actions"><button class="btn sm" type="submit">{{ __('Save') }}</button></p>
</form>
@endforeach
@endif
@endcan
@if ($requests->isNotEmpty())
<h2>{{ __('Waiting for approval') }}</h2>
<div class="card"><ul>@foreach ($requests as $r)<li>{{ __(':name (asked :d)', ['name' => $r->client->name, 'd' => $r->created_at->format('Y-m-d')]) }}</li>@endforeach</ul></div>
@endif

@can('user.manage')
<form class="card form" method="POST" action="{{ route('clients.request') }}">
    @csrf
    <h2>{{ __('Ask a client for access') }}</h2>
    <label>{{ __('Their connection code (shown to their administrator under Accountant access)') }}</label>
    <input name="code" value="{{ old('code') }}" required>
    @error('code')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('Note (optional)') }}</label><input name="message" value="{{ old('message') }}">
    <p class="actions"><button class="btn" type="submit">{{ __('Send request') }}</button></p>
</form>
@endcan
@endsection
