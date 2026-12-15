@extends('platform.layout')
@section('title', $organization->name)
@section('content')
<div class="bar"><h1>{{ $organization->name }}</h1><a class="btn ghost" href="{{ route('platform.organizations') }}">All organisations</a></div>
<div class="card">
    <p>Status: <strong>{{ ucfirst($organization->status) }}</strong>. Created {{ $organization->created_at->format('Y-m-d') }}.</p>
    @if (auth('platform')->user()->canManage())
    <form method="POST" action="{{ route('platform.organization.status', $organization) }}">
        @csrf
        @if ($organization->status === 'active')
            <input type="hidden" name="status" value="suspended">
            <label>Reason (kept in the audit log)</label><input name="reason" required>
            @error('reason')<div class="err">{{ $message }}</div>@enderror
            <p><button class="btn danger" type="submit" onsubmit="return confirm('Suspend this organisation? Everyone in it is locked out.')">Suspend</button></p>
        @else
            <input type="hidden" name="status" value="active">
            <p><button class="btn ok" type="submit">Reactivate</button></p>
        @endif
    </form>
    @endif
</div>
<h2>Companies</h2>
<div class="card scroll"><table><thead><tr><th>Name</th><th>People with access</th></tr></thead><tbody>
    @foreach ($organization->companies as $c)<tr><td>{{ $c->name }}</td><td>{{ $c->users_count }}</td></tr>@endforeach
</tbody></table></div>
<h2>People</h2>
<div class="card scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role here</th><th>Membership</th></tr></thead><tbody>
    @foreach ($members as $m)<tr><td>{{ $m->user->name }}</td><td>{{ $m->user->email }}</td><td>{{ $m->role->name }}</td><td>{{ $m->status }}</td></tr>@endforeach
</tbody></table></div>
@endsection
