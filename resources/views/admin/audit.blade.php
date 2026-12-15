@extends('layouts.app')
@section('title', 'Audit log')
@section('content')
<h1>Audit log</h1>
<form class="filters" method="GET">
    <select name="type" onchange="this.form.submit()">
        <option value="">All record types</option>
        @foreach ($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach
    </select>
</form>
<div class="card scroll"><table>
    <thead><tr><th>When</th><th>User</th><th>Via</th><th>Action</th><th>Record</th><th>Changes</th></tr></thead>
    <tbody>
    @forelse ($logs as $l)
        <tr>
            <td>{{ $l->created_at->format('Y-m-d H:i:s') }}</td>
            <td>{{ $l->user?->name ?? 'System' }}</td><td>{{ $l->via?->name }}</td>
            <td>{{ ucfirst($l->action) }}</td>
            <td>{{ $l->auditable_type }} #{{ $l->auditable_id }}</td>
            <td><pre class="diff">{{ $l->diff ? json_encode($l->diff, JSON_UNESCAPED_UNICODE) : '' }}</pre></td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Nothing recorded yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $logs->links() }}
@endsection
