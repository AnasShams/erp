@extends('layouts.app')
@section('title', 'Support access')
@section('content')
<h1>Support access</h1>
<p class="muted">Our staff cannot see your data unless you open this. While it is open they can only look, never change anything, and every page they open is listed below. It closes by itself.</p>

<form class="card form" method="POST" action="{{ route('support.store') }}">
    @csrf
    <label>Open for how many hours? (1 to 168)</label><input type="number" name="hours" value="{{ old('hours', 24) }}" min="1" max="168" required>
    @error('hours')<div class="err">{{ $message }}</div>@enderror
    <label>What do you need help with? (optional)</label><input name="note" value="{{ old('note') }}">
    <p class="actions"><button class="btn" type="submit">Open support access</button></p>
</form>

<h2>Openings</h2>
<div class="card scroll"><table>
    <thead><tr><th>Opened</th><th>Until</th><th>Note</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @forelse ($grants as $g)
        <tr><td>{{ $g->created_at->format('Y-m-d H:i') }}</td><td>{{ $g->expires_at->format('Y-m-d H:i') }}</td><td>{{ $g->note }}</td>
            <td>{{ $g->revoked_at ? 'Closed' : ($g->isLive() ? 'Open' : 'Expired') }}</td>
            <td>@if ($g->isLive())<form method="POST" action="{{ route('support.revoke', $g) }}">@csrf<button class="btn danger sm">Close now</button></form>@endif</td></tr>
    @empty<tr><td colspan="5" class="muted">Never opened.</td></tr>@endforelse
    </tbody>
</table></div>

<h2>What our staff opened</h2>
<div class="card scroll"><table>
    <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
    <tbody>
    @forelse ($activity as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->staff ?? '—' }}</td><td>{{ $a->action }}</td></tr>
    @empty<tr><td colspan="3" class="muted">Nothing yet.</td></tr>@endforelse
    </tbody>
</table></div>
@endsection
