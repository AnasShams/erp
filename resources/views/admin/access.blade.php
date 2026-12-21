@extends('layouts.app')
@section('title', __('Accountant access'))
@section('content')
<h1>{{ __('Accountant access') }}</h1>
<p class="muted">{{ __('An accounting firm can work inside your books only if you allow it here. You choose what they may do and in which companies, can set an end date, and can take it back at any moment.') }}</p>

<div class="card">
    <p>{{ __('Your connection code:') }} <code style="font-size:1.2em">{{ $organization->connect_code }}</code></p>
    <p class="muted">{{ __('Give this code to your accountant. They enter it to ask for access; nothing happens until you approve below.') }}</p>
    <form method="POST" action="{{ route('access.code') }}" onsubmit="return confirm(@js(__('Make a new code? The current one stops working.')))">@csrf<button class="btn ghost sm">{{ __('Make a new code') }}</button></form>
</div>

@foreach ($requests as $r)
<form class="card form" method="POST" action="{{ route('access.approve', $r) }}">
    @csrf
    <h2>{{ __(':name asks for access', ['name' => $r->firm->name]) }}</h2>
    <p class="muted">{{ __('Requested by :user', ['user' => $r->requester?->name ?? __('a firm user')]) }}{{ $r->message ? ': '.$r->message : '' }}</p>
    <label>{{ __('What may they do?') }}</label>
    @foreach (config('erp.access_templates') as $key => [$label])<label><input type="checkbox" name="templates[]" value="{{ $key }}"> {{ $label }}</label>@endforeach
    @error('templates')<div class="err">{{ __('Choose at least one.') }}</div>@enderror
    <label>{{ __('In which companies?') }}</label>
    @foreach ($companies as $c)<label><input type="checkbox" name="companies[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach
    @error('companies')<div class="err">{{ __('Choose at least one company.') }}</div>@enderror
    <label><input type="checkbox" name="read_only" value="1" checked> {{ __('Look only, no changes') }}</label>
    <label>{{ __('Ends on (empty = until you take it back)') }}</label><input type="date" name="expires_at">
    @error('expires_at')<div class="err">{{ $message }}</div>@enderror
    <p class="actions"><button class="btn ok" type="submit">{{ __('Approve') }}</button></p>
</form>
<form method="POST" action="{{ route('access.reject', $r) }}">@csrf<button class="btn ghost sm">{{ __('Decline :name', ['name' => $r->firm->name]) }}</button></form>
@endforeach

<h2>{{ __('Who has access') }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Firm') }}</th><th>{{ __('May do') }}</th><th>{{ __('Mode') }}</th><th>{{ __('Ends') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($grants as $g)
        <tr>
            <td>{{ $g->firm->name }}</td>
            <td>{{ collect($g->templates)->map(fn ($t) => config("erp.access_templates.$t.0"))->implode(', ') }}</td>
            <td>{{ $g->read_only ? __('Look only') : __('Can change') }}</td>
            <td>{{ $g->expires_at?->format('Y-m-d') ?? __('No end') }}</td>
            <td>{{ __(ucfirst($g->status())) }}</td>
            <td>@if ($g->status() === 'active')<form method="POST" action="{{ route('access.revoke', $g) }}" onsubmit="return confirm(@js(__('End their access now?')))">@csrf<button class="btn danger sm">{{ __('End access') }}</button></form>@endif</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('No firm has access.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>

<h2>{{ __('What they did lately') }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('What') }}</th></tr></thead>
    <tbody>
    @forelse ($activity as $a)<tr><td>{{ $a->created_at }}</td><td>{{ $a->user_name ?? '—' }}</td><td>{{ $a->action }}</td></tr>
    @empty<tr><td colspan="3" class="muted">{{ __('Nothing yet.') }}</td></tr>@endforelse
    </tbody>
</table></div>
@endsection
