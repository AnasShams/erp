@extends('platform.layout')
@section('title', 'Plans')
@section('content')
<div class="bar"><h1>Plans</h1></div>
<p class="muted">Limits and switches live here, not in code. Changes apply to everyone on the plan from their next request. "unlimited" removes a limit.</p>
@foreach ($plans as $plan)
    @php $v = $plan->entitlements(); @endphp
    <form class="card form" method="POST" action="{{ route('platform.plans.update', $plan) }}">
        @csrf
        <h2>{{ $plan->name }}</h2>
        <label>Price per month (SAR, empty = not sold online)</label><input name="price_monthly" value="{{ old('price_monthly', $plan->price_monthly) }}" @disabled(! auth('platform')->user()->canManage())>
        <label>Price per year (SAR, empty = not sold online)</label><input name="price_yearly" value="{{ old('price_yearly', $plan->price_yearly) }}" @disabled(! auth('platform')->user()->canManage())>
        @error('price_monthly')<div class="err">{{ $message }}</div>@enderror @error('price_yearly')<div class="err">{{ $message }}</div>@enderror
        @foreach (config('erp.entitlements') as $key => [$label, $type])
            @php $field = 'e.'.str_replace('.', '_', $key); $name = 'e['.str_replace('.', '_', $key).']'; @endphp
            @if ($type === 'bool')
                <label><input type="checkbox" name="{{ $name }}" value="1" @checked(($v[$key] ?? 'false') === 'true') @disabled(! auth('platform')->user()->canManage())> {{ $label }}</label>
            @else
                <label>{{ $label }}</label><input name="{{ $name }}" value="{{ old($field, $v[$key] ?? '0') }}" @disabled(! auth('platform')->user()->canManage())>
                @error($field)<div class="err">Use a whole number or "unlimited".</div>@enderror
            @endif
        @endforeach
        @if (auth('platform')->user()->canManage())<p class="actions"><button class="btn" type="submit">Save {{ $plan->name }}</button></p>@endif
    </form>
@endforeach
@endsection
