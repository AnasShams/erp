@extends('layouts.app')
@section('title', __('Bank reconciliation'))
@section('content')
<h1>{{ __('Bank reconciliation') }}</h1>
<p class="muted">{{ __('Import the bank\'s statement as a CSV with the columns date, description, amount (money in positive, money out negative). Lines are matched with postings on the bank account when the amount is the same.') }}</p>
<div class="card">
    <form method="POST" action="{{ route('accounting.bank.import') }}" enctype="multipart/form-data" style="display:inline">@csrf
        <input type="file" name="file" accept=".csv,.txt" required> <button class="btn" type="submit">{{ __('Import statement') }}</button></form>
    <form method="POST" action="{{ route('accounting.bank.auto') }}" style="display:inline">@csrf <button class="btn ok" type="submit">{{ __('Auto-match (same amount, within 7 days)') }}</button></form>
    @error('file')<div class="err">{{ $message }}</div>@enderror
</div>

<h2>{{ __('On the statement, not yet matched (:count)', ['count' => $statement->count()]) }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Description') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Match with a posting of the same amount') }}</th></tr></thead>
    <tbody>
    @forelse ($statement as $s)
        <tr><td>{{ $s->line_date->format('Y-m-d') }}</td><td>{{ $s->description }}</td><td class="num">{{ number_format($s->amount, 2) }}</td>
            <td>@php $options = $ledger->filter(fn ($l) => bccomp(bcsub($l->debit, $l->credit, 2), $s->amount, 2) === 0); @endphp
                @if ($options->isNotEmpty())
                <form method="POST" action="{{ route('accounting.bank.match', $s) }}">@csrf
                    <select name="journal_line_id">@foreach ($options as $o)<option value="{{ $o->id }}">{{ $o->entry->date->format('Y-m-d') }} {{ $o->entry->number }} {{ $o->entry->memo }}</option>@endforeach</select>
                    <button class="btn sm">{{ __('Match') }}</button></form>
                @else<span class="muted">{{ __('No posting with this amount') }}</span>@endif</td></tr>
    @empty<tr><td colspan="4" class="muted">{{ __('Nothing waiting.') }}</td></tr>@endforelse
    </tbody>
</table></div>

<h2>{{ __('In the books, not on a statement (:count)', ['count' => $ledger->count()]) }}</h2>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Entry') }}</th><th>{{ __('Memo') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
    <tbody>@forelse ($ledger as $l)<tr><td>{{ $l->entry->date->format('Y-m-d') }}</td><td><a href="{{ route('accounting.journal.show', $l->entry) }}">{{ $l->entry->number }}</a></td><td>{{ $l->entry->memo }}</td><td class="num">{{ number_format($l->debit - $l->credit, 2) }}</td></tr>@empty<tr><td colspan="4" class="muted">{{ __('Everything is matched.') }}</td></tr>@endforelse</tbody>
</table></div>

<h2>{{ __('Recently matched') }}</h2>
<div class="card scroll"><table>
    <tbody>@forelse ($matched as $m)<tr><td>{{ $m->line_date->format('Y-m-d') }}</td><td>{{ $m->description }}</td><td class="num">{{ number_format($m->amount, 2) }}</td><td>{{ $m->journalLine->entry->number }}</td>
        <td><form method="POST" action="{{ route('accounting.bank.unmatch', $m) }}">@csrf<button class="btn ghost sm">{{ __('Undo') }}</button></form></td></tr>@empty<tr><td class="muted">{{ __('None yet.') }}</td></tr>@endforelse</tbody>
</table></div>
@endsection
