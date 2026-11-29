@extends('layouts.app')
@section('title', 'Journal')
@section('content')
<div class="bar"><h1>Journal</h1>@can('journal.create')<a class="btn" href="{{ route('accounting.journal.create') }}">Manual entry</a>@endcan</div>
<div class="card scroll"><table>
    <thead><tr><th>Number</th><th>Date</th><th>Memo</th><th>Source</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @forelse ($entries as $e)
        <tr>
            <td><a href="{{ route('accounting.journal.show', $e) }}">{{ $e->number }}</a></td>
            <td>{{ $e->date->format('Y-m-d') }}</td><td>{{ $e->memo }}</td>
            <td class="muted">{{ $e->source_type ? class_basename($e->source_type) . ' #' . $e->source_id : 'Manual' }}</td>
            <td class="num">{{ number_format($e->total_debit, 2) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No entries yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $entries->links() }}
@endsection
