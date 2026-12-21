@extends('layouts.app')
@section('title', __('Close periods'))
@section('content')
<h1>{{ __('Close periods') }}</h1>
<p>{{ __('Books closed through:') }} <strong>{{ $closedThrough ?? 'nothing is closed' }}</strong>{{ __('. While a date is closed, no entry can be posted on or before it, so reports for those dates stay as they were filed.') }}</p>
<form class="card form" method="POST" action="{{ route('accounting.periods.store') }}">
    @csrf
    <label>{{ __('Close the books through (leave empty to reopen everything)') }}</label>
    <input type="date" name="closed_through" value="{{ old('closed_through', $closedThrough) }}">
    @error('closed_through')<div class="err">{{ $message }}</div>@enderror
    <label>{{ __('Note (optional)') }}</label><input name="note" value="{{ old('note') }}">
    <p class="muted">{{ __('Must be before today. Moving the date earlier reopens the periods after it; every change is kept below.') }}</p>
    <p class="actions"><button class="btn" type="submit" onclick="return confirm(@js(__('Change the closing date?')))">{{ __('Save') }}</button></p>
</form>
<h2>{{ __('History') }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('Closed through') }}</th><th>{{ __('Note') }}</th></tr></thead>
    <tbody>@forelse ($history as $h)<tr><td>{{ $h->created_at->format('Y-m-d H:i') }}</td><td>{{ $h->user?->name }}</td><td>{{ $h->closed_through?->format('Y-m-d') ?? __('Reopened') }}</td><td>{{ $h->note }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('Never closed.') }}</td></tr>@endforelse</tbody>
</table></div>
@endsection
