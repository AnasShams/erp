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
<h2>Subscription</h2>
<div class="card">
    @if ($subscription)
    <p>@foreach ($usage as $label => $u){{ $label }}: <strong>{{ $u }}</strong>@if (! $loop->last) · @endif @endforeach</p>
    @if (auth('platform')->user()->canManage())
    <form method="POST" action="{{ route('platform.organization.subscription', $organization) }}">
        @csrf
        <div class="row">
            <div><label>Plan</label><select name="plan_id">@foreach ($plans as $p)<option value="{{ $p->id }}" @selected($subscription->plan_id === $p->id)>{{ $p->name }}</option>@endforeach</select></div>
            <div><label>Status</label><select name="status">@foreach (['trialing', 'active', 'cancelled'] as $s)<option @selected($subscription->status === $s)>{{ $s }}</option>@endforeach</select></div>
            <div><label>Billing</label><select name="billing_cycle">@foreach (['monthly', 'annual'] as $c)<option @selected($subscription->billing_cycle === $c)>{{ $c }}</option>@endforeach</select></div>
            <div><label>Ends (empty = never)</label><input type="date" name="ends_at" value="{{ $subscription->ends_at?->format('Y-m-d') }}"></div>
        </div>
        @error('ends_at')<div class="err">{{ $message }}</div>@enderror
        <p><button class="btn" type="submit">Save subscription</button></p>
    </form>
    @else
    <p>{{ $subscription->plan->name }}, {{ $subscription->status }}, ends {{ $subscription->ends_at?->format('Y-m-d') ?? 'never' }}.</p>
    @endif
    <details><summary>History</summary><table><tbody>
        @foreach ($events as $e)<tr><td>{{ $e->created_at }}</td><td>{{ $e->type }}</td><td><pre class="diff">{{ $e->meta }}</pre></td></tr>@endforeach
    </tbody></table></details>
    @else
    <p class="muted">No subscription. The organisation is locked.</p>
    @endif
</div>
<h2>Payments</h2>
<div class="card scroll">
@if ($payments->isEmpty())<p class="muted">No plan payments yet.</p>@else
<table><thead><tr><th>Date</th><th>Plan</th><th>Amount</th><th>Status</th><th>Receipt</th><th>Paid until</th><th>Tap charge</th></tr></thead><tbody>
    @foreach ($payments as $p)<tr><td>{{ $p->created_at->format('Y-m-d H:i') }}</td><td>{{ $p->plan?->name }} · {{ $p->billing_cycle }}</td><td>{{ number_format($p->amount, 2) }} {{ $p->currency }}</td><td>{{ $p->status }}{{ $p->status === 'failed' && $p->message ? ': '.$p->message : '' }}</td><td>{{ $p->receipt_number }}</td><td>{{ $p->period_ends_at?->format('Y-m-d') }}</td><td><code>{{ $p->tap_charge_id }}</code></td></tr>@endforeach
</tbody></table>@endif
</div>
<h2>Companies</h2>
<div class="card scroll"><table><thead><tr><th>Name</th><th>People with access</th></tr></thead><tbody>
    @foreach ($organization->companies as $c)<tr><td>{{ $c->name }}</td><td>{{ $c->users_count }}</td></tr>@endforeach
</tbody></table></div>
<h2>Support access</h2>
<div class="card">
@forelse ($supportGrants as $g)
    <form method="POST" action="{{ route('platform.support.enter', [$organization, $g]) }}">@csrf
        Open until {{ $g->expires_at->format('Y-m-d H:i') }}{{ $g->note ? ' ('.$g->note.')' : '' }} <button class="btn sm">Enter, read-only</button></form>
@empty
    <p class="muted">The organisation has not opened support access. Ask its owner to create it under Support access.</p>
@endforelse
</div>
<h2>People</h2>
<div class="card scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role here</th><th>Membership</th></tr></thead><tbody>
    @foreach ($members as $m)<tr><td>{{ $m->user->name }}</td><td>{{ $m->user->email }}</td><td>{{ $m->role->name }}</td><td>{{ $m->status }}</td></tr>@endforeach
</tbody></table></div>
@endsection
