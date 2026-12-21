@extends('layouts.app')
@section('title', $entry->number)
@section('content')
<h1>{{ $entry->number }}</h1>
<div class="card">
    <dl class="kv">
        <dt>{{ __('Date') }}</dt><dd>{{ $entry->date->format('Y-m-d') }}</dd>
        <dt>{{ __('Memo') }}</dt><dd>{{ $entry->memo }}</dd>
        <dt>{{ __('Source') }}</dt><dd>{{ $entry->source_type ? class_basename($entry->source_type) . ' #' . $entry->source_id : __('Manual entry') }}</dd>
        <dt>{{ __('Posted by') }}</dt><dd>{{ $entry->user?->name ?? __('System') }}</dd>
        @if ($entry->original)<dt>{{ __('Reverses') }}</dt><dd><a href="{{ route('accounting.journal.show', $entry->original) }}">{{ $entry->original->number }}</a></dd>@endif
        @if ($entry->reversal)<dt>{{ __('Reversed by') }}</dt><dd><a href="{{ route('accounting.journal.show', $entry->reversal) }}">{{ $entry->reversal->number }}</a></dd>@endif
    </dl>
</div>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Account') }}</th><th class="num">{{ __('Debit') }}</th><th class="num">{{ __('Credit') }}</th></tr></thead>
    <tbody>
    @foreach ($entry->lines as $l)
        <tr>
            <td>{{ $l->account->code }} · {{ $l->account->name }}</td>
            <td class="num">{{ (float) $l->debit > 0 ? number_format($l->debit, 2) : '' }}</td>
            <td class="num">{{ (float) $l->credit > 0 ? number_format($l->credit, 2) : '' }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr><td>{{ __('Total') }}</td><td class="num">{{ number_format($entry->lines->sum('debit'), 2) }}</td><td class="num">{{ number_format($entry->lines->sum('credit'), 2) }}</td></tr></tfoot>
</table></div>
@if (! $entry->source_type && ! $entry->reversal && ! $entry->reversal_of_id && auth()->user()->can('journal.reverse'))
    <form method="POST" action="{{ route('accounting.journal.reverse', $entry) }}" onsubmit="return confirm(@js(__('Post an opposite entry that cancels this one?')))">@csrf<button class="btn ghost">{{ __('Reverse this entry') }}</button></form>
@endif
<p><a href="{{ route('accounting.journal') }}">{{ __('← Back to journal') }}</a></p>
@endsection
