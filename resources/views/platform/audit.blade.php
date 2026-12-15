@extends('platform.layout')
@section('title', 'Platform audit log')
@section('content')
<div class="bar"><h1>Platform audit log</h1></div>
<div class="card scroll"><table>
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Target</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($logs as $l)
        <tr>
            <td>{{ $l->created_at->format('Y-m-d H:i:s') }}</td><td>{{ $l->user?->email ?? 'unknown' }}</td><td>{{ $l->action }}</td>
            <td>{{ $l->target_type }} {{ $l->target_id }}</td><td><pre class="diff">{{ $l->meta ? json_encode($l->meta, JSON_UNESCAPED_UNICODE) : '' }}</pre></td><td>{{ $l->ip }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Nothing yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $logs->links() }}
@endsection
