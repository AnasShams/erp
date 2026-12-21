@extends('layouts.app')
@section('title', __('Support access'))
@section('content')
<h1>{{ __('Support access') }}</h1>
<p class="muted">{{ __('Our staff cannot see your data unless you open this. While it is open they can only look, never change anything, and every page they open is listed below. It closes by itself.') }}</p>

<form class="card form" method="POST" action="{{ route('support.store') }}">
    @csrf
    <label>{{ __('Open for how many hours? (1 to 168)') }}</label><input type="number" name="hours" value="{{ old('hours', 24) }}" min="1" max="168" required>
    @error('hours')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('What do you need help with? (optional)') }}</label><input name="note" value="{{ old('note') }}">
    <p class="actions"><button class="btn" type="submit">{{ __('Open support access') }}</button></p>
</form>

<h2>{{ __('Openings') }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Opened') }}</th><th>{{ __('Until') }}</th><th>{{ __('Note') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($grants as $g)
        <tr><td>{{ $g->created_at->format('Y-m-d H:i') }}</td><td>{{ $g->expires_at->format('Y-m-d H:i') }}</td><td>{{ $g->note }}</td>
            <td>{{ $g->revoked_at ? __('Closed') : ($g->isLive() ? __('Open') : __('Expired')) }}</td>
            <td>@if ($g->isLive())<form method="POST" action="{{ route('support.revoke', $g) }}">@csrf<button class="btn danger sm">{{ __('Close now') }}</button></form>@endif</td></tr>
    @empty<tr><td colspan="5" class="muted">{{ __('Never opened.') }}</td></tr>@endforelse
    </tbody>
</table></div>

<h2>{{ __('What our staff opened') }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('What') }}</th></tr></thead>
    <tbody>
    @forelse ($activity as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->staff ?? '—' }}</td><td>{{ $a->action }}</td></tr>
    @empty<tr><td colspan="3" class="muted">{{ __('Nothing yet.') }}</td></tr>@endforelse
    </tbody>
</table></div>
@endsection
