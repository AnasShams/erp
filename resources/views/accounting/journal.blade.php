@extends('layouts.app')
@section('title', __('Journal'))
@section('content')
<div class="bar"><h1>{{ __('Journal') }}</h1>@can('journal.create')<a class="btn" href="{{ route('accounting.journal.create') }}">{{ __('Manual entry') }}</a>@endcan</div>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Memo') }}</th><th>{{ __('Source') }}</th><th class="num">{{ __('Amount') }}</th></tr></thead>
    <tbody>
    @forelse ($entries as $e)
        <tr>
            <td><a href="{{ route('accounting.journal.show', $e) }}">{{ $e->number }}</a></td>
            <td>{{ $e->date->format('Y-m-d') }}</td><td>{{ $e->memo }}</td>
            <td class="muted">{{ $e->source_type ? class_basename($e->source_type) . ' #' . $e->source_id : __('Manual') }}</td>
            <td class="num">{{ number_format($e->total_debit, 2) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">{{ __('No entries yet.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $entries->links() }}
@endsection
