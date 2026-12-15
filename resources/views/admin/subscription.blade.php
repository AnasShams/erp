@extends('layouts.app')
@section('title', 'Plan & usage')
@section('content')
<h1>Plan &amp; usage</h1>
<div class="card">
    <p>Plan: <strong>{{ $subscription->plan->name }}</strong> · Status: <strong>{{ ucfirst($subscription->status) }}</strong>
    @if ($subscription->ends_at) · {{ $subscription->status === 'trialing' ? 'Trial ends' : 'Current period ends' }} {{ $subscription->ends_at->format('Y-m-d') }} @endif</p>
    <p class="muted">To change plan or continue after a trial, contact us. Payment by card is not available yet.</p>
</div>
<div class="card scroll"><table>
    <thead><tr><th>What</th><th>Included</th></tr></thead>
    <tbody>
    @foreach ($rows as $key => $r)
        @continue($r['type'] === 'limit' && $r['used'] === null && $r['limit'] === 0)
        <tr><td>{{ $r['label'] }}</td><td>
            @if ($r['type'] === 'bool') {{ $r['enabled'] ? 'Yes' : 'Not in your plan' }}
            @else {{ $r['used'] ?? '–' }} of {{ $r['limit'] ?? 'unlimited' }} @endif
        </td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
