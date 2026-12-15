@extends('layouts.app')
@section('title', 'Accountant access')
@section('content')
<h1>Accountant access</h1>
<p class="muted">An accounting firm can work inside your books only if you allow it here. You choose what they may do and in which companies, can set an end date, and can take it back at any moment.</p>

<div class="card">
    <p>Your connection code: <code style="font-size:1.2em">{{ $organization->connect_code }}</code></p>
    <p class="muted">Give this code to your accountant. They enter it to ask for access; nothing happens until you approve below.</p>
    <form method="POST" action="{{ route('access.code') }}" onsubmit="return confirm('Make a new code? The current one stops working.')">@csrf<button class="btn ghost sm">Make a new code</button></form>
</div>

@foreach ($requests as $r)
<form class="card form" method="POST" action="{{ route('access.approve', $r) }}">
    @csrf
    <h2>{{ $r->firm->name }} asks for access</h2>
    <p class="muted">Requested by {{ $r->requester?->name ?? 'a firm user' }}{{ $r->message ? ': '.$r->message : '' }}</p>
    <label>What may they do?</label>
    @foreach (config('erp.access_templates') as $key => [$label])<label><input type="checkbox" name="templates[]" value="{{ $key }}"> {{ $label }}</label>@endforeach
    @error('templates')<div class="err">Choose at least one.</div>@enderror
    <label>In which companies?</label>
    @foreach ($companies as $c)<label><input type="checkbox" name="companies[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach
    @error('companies')<div class="err">Choose at least one company.</div>@enderror
    <label><input type="checkbox" name="read_only" value="1" checked> Look only, no changes</label>
    <label>Ends on (empty = until you take it back)</label><input type="date" name="expires_at">
    @error('expires_at')<div class="err">{{ $message }}</div>@enderror
    <p class="actions"><button class="btn ok" type="submit">Approve</button></p>
</form>
<form method="POST" action="{{ route('access.reject', $r) }}">@csrf<button class="btn ghost sm">Decline {{ $r->firm->name }}</button></form>
@endforeach

<h2>Who has access</h2>
<div class="card scroll"><table>
    <thead><tr><th>Firm</th><th>May do</th><th>Mode</th><th>Ends</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($grants as $g)
        <tr>
            <td>{{ $g->firm->name }}</td>
            <td>{{ collect($g->templates)->map(fn ($t) => config("erp.access_templates.$t.0"))->implode(', ') }}</td>
            <td>{{ $g->read_only ? 'Look only' : 'Can change' }}</td>
            <td>{{ $g->expires_at?->format('Y-m-d') ?? 'No end' }}</td>
            <td>{{ ucfirst($g->status()) }}</td>
            <td>@if ($g->status() === 'active')<form method="POST" action="{{ route('access.revoke', $g) }}" onsubmit="return confirm('End their access now?')">@csrf<button class="btn danger sm">End access</button></form>@endif</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">No firm has access.</td></tr>
    @endforelse
    </tbody>
</table></div>

<h2>What they did lately</h2>
<div class="card scroll"><table>
    <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
    <tbody>
    @forelse ($activity as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->user_name ?? '—' }}</td><td>{{ $a->action }}</td></tr>
    @empty<tr><td colspan="3" class="muted">Nothing yet.</td></tr>@endforelse
    </tbody>
</table></div>
@endsection
