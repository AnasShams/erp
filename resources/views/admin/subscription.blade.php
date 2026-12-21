@extends('layouts.app')
@section('title', __('Plan & usage'))
@section('content')
<h1>{{ __('Plan & usage') }}</h1>
<div class="card">
    <p>{{ __('Plan:') }} <strong>{{ $subscription->plan->name }}</strong> {{ __('· Status:') }} <strong>{{ __(ucfirst($subscription->status)) }}</strong>
    @if ($subscription->ends_at) · {{ $subscription->status === 'trialing' ? __('Trial ends') : __('Current period ends') }} {{ $subscription->ends_at->format('Y-m-d') }} @endif</p>
    <p class="muted">{{ __('To change plan or continue after a trial, contact us. Payment by card is not available yet.') }}</p>
</div>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('What') }}</th><th>{{ __('Included') }}</th></tr></thead>
    <tbody>
    @foreach ($rows as $key => $r)
        @continue($r['type'] === 'limit' && $r['used'] === null && $r['limit'] === 0)
        <tr><td>{{ __($r['label']) }}</td><td>
            @if ($r['type'] === 'bool') {{ $r['enabled'] ? __('Yes') : __('Not in your plan') }}
            @else {{ __(':used of :limit', ['used' => $r['used'] ?? '–', 'limit' => $r['limit'] ?? __('unlimited')]) }} @endif
        </td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
