@extends('layouts.app')
@section('title', __('Audit log'))
@section('content')
<h1>{{ __('Audit log') }}</h1>
<form class="filters" method="GET">
    <select name="type" onchange="this.form.submit()">
        <option value="">{{ __('All record types') }}</option>
        @foreach ($types as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ $t }}</option>@endforeach
    </select>
</form>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('When') }}</th><th>{{ __('User') }}</th><th>{{ __('Via') }}</th><th>{{ __('Action') }}</th><th>{{ __('Record') }}</th><th>{{ __('Changes') }}</th></tr></thead>
    <tbody>
    @forelse ($logs as $l)
        <tr>
            <td>{{ $l->created_at->format('Y-m-d H:i:s') }}</td>
            <td>{{ $l->user?->name ?? __('System') }}</td><td>{{ $l->via?->name }}</td>
            <td>{{ __(ucfirst($l->action)) }}</td>
            <td>{{ $l->auditable_type }} #{{ $l->auditable_id }}</td>
            <td><pre class="diff">{{ $l->diff ? json_encode($l->diff, JSON_UNESCAPED_UNICODE) : '' }}</pre></td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('Nothing recorded yet.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $logs->links() }}
@endsection
