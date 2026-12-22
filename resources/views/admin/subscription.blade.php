@extends('layouts.app')
@section('title', __('Plan & usage'))
@section('content')
<h1>{{ __('Plan & usage') }}</h1>
<div class="card">
    <p>{{ __('Plan:') }} <strong>{{ $subscription->plan->name }}</strong> {{ __('· Status:') }} <strong>{{ __(ucfirst($subscription->status)) }}</strong>
    @if ($subscription->ends_at) · {{ $subscription->status === 'trialing' ? __('Trial ends') : __('Current period ends') }} {{ $subscription->ends_at->format('Y-m-d') }} @endif</p>
    @if ($errors->has('billing'))<p class="err">{{ $errors->first('billing') }}</p>@endif
    @if ($plans->isEmpty())<p class="muted">{{ __('To change plan or continue after a trial, contact us. Payment by card is not available yet.') }}</p>@endif
</div>

@if ($plans->isNotEmpty())
<div class="card">
    <h2>{{ __('Choose a plan') }}</h2>
    @if ($testMode)<p class="muted">{{ __('Test mode: no real money is taken. Pay with one of Tap\'s test cards.') }}</p>@endif
    <table><thead><tr><th>{{ __('Plan') }}</th><th class="num">{{ __('Per month') }}</th><th class="num">{{ __('Per year') }}</th><th></th></tr></thead><tbody>
    @foreach ($plans as $p)
        @php $current = $subscription->status === 'active' && $subscription->ends_at?->isFuture() && $p->id === $subscription->plan_id; @endphp
        <tr><td>{{ $p->name }} @if ($current)<span class="badge paid">{{ __('Current plan') }}</span>@endif</td>
            <td class="num">{{ $p->price_monthly !== null ? number_format($p->price_monthly, 2).' '.$currency : '–' }}</td>
            <td class="num">{{ $p->price_yearly !== null ? number_format($p->price_yearly, 2).' '.$currency : '–' }}</td>
            <td><form method="POST" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}">
                @if ($p->price_monthly !== null)<button class="btn ghost sm" name="cycle" value="monthly">{{ $current ? __('Add a month') : __('Pay monthly') }}</button>@endif
                @if ($p->price_yearly !== null)<button class="btn sm" name="cycle" value="yearly">{{ $current ? __('Add a year') : __('Pay yearly') }}</button>@endif
            </form></td></tr>
    @endforeach
    </tbody></table>
</div>
@endif

@if ($payments->isNotEmpty())
<div class="card scroll">
    <h2>{{ __('Payments') }}</h2>
    <table><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Plan') }}</th><th class="num">{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Paid until') }}</th><th></th></tr></thead><tbody>
    @foreach ($payments as $pay)
        <tr><td>{{ $pay->created_at->format('Y-m-d') }}</td><td>{{ $pay->plan?->name }} · {{ __($pay->billing_cycle) }}</td><td class="num">{{ number_format($pay->amount, 2) }} {{ $pay->currency }}</td>
            <td>@include('partials.status', ['status' => $pay->status])</td><td>{{ $pay->period_ends_at?->format('Y-m-d') }}</td><td>@if ($pay->status === 'paid' && $pay->receipt_number)<a href="{{ route('billing.receipt', $pay) }}">{{ __('Receipt') }} {{ $pay->receipt_number }}</a>@endif</td></tr>
    @endforeach
    </tbody></table>
</div>
@endif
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
