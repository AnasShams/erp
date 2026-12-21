@extends('layouts.app')
@section('title', 'E-invoicing')
@section('content')
<h1>E-invoicing (ZATCA Phase 2)</h1>
<p class="muted">Registers {{ $company->name }} with ZATCA so its invoices can be signed and sent. Do the steps in order.</p>

@if($errors->has('einvoice'))<div class="flash error">{{ $errors->first('einvoice') }}</div>@endif

<div class="card">
    <h2>Status: {{ $unit ? ['new' => 'not registered', 'compliance' => 'compliance certificate received', 'active' => 'registered, ready to send'][$unit->status] ?? $unit->status : 'not registered' }}@if($unit) <span class="muted">({{ $unit->environment }})</span>@endif</h2>
    @if($missing)
        <p class="err">Still missing for {{ $company->name }}: {{ implode(', ', $missing) }}. Fill these in under Companies, in the form for {{ $company->name }} (each company has its own), then reload this page. The company shown here is the one selected at the top of the page.</p>
    @endif
</div>

@if($unit && $unit->status === 'active')
<div class="card">
    <h2>Go-live check</h2>
    <table><tbody>
    @foreach($checks as [$label, $ok, $todo])
        <tr><td style="width:2em">{{ $ok ? '✔' : '✖' }}</td><td>{{ $label }}@unless($ok)<div class="muted">{{ $todo }}</div>@endunless</td></tr>
    @endforeach
    </tbody></table>
</div>

<div class="card">
    <h2>Documents</h2>
    <p class="muted">{{ $sent }} accepted by ZATCA. @if($attention->isEmpty())Nothing is waiting.@else {{ $attention->count() }} not yet accepted:@endif</p>
    @if($attention->isNotEmpty())
    <table><thead><tr><th>Document</th><th>Status</th><th>Messages</th><th></th></tr></thead><tbody>
    @foreach($attention as $d)
        <tr><td>{{ $d->subject?->number }}</td><td>@include('partials.status', ['status' => $d->status])</td>
            <td>@foreach(($d->response['messages'] ?? []) as $m)<div>{{ $m }}</div>@endforeach</td>
            <td><form method="POST" action="{{ route('einvoice.retry', $d) }}">@csrf<button class="btn ghost sm" type="submit">Send again</button></form></td></tr>
    @endforeach
    </tbody></table>
    <form method="POST" action="{{ route('einvoice.send') }}">@csrf<p class="actions"><button class="btn" type="submit">Send waiting documents now</button></p></form>
    @endif
</div>
@endif

@if($unit && $unit->status === 'active')
<form class="card form" method="POST" action="{{ route('einvoice.renew') }}" autocomplete="off">
    @csrf
    <fieldset>
        <legend>Renew the certificate</legend>
        <p class="muted">{{ $expires ? 'The certificate expires on '.$expires->format('j M Y').'.' : '' }} Renew it before then: get a new one-time password in the Fatoora portal and enter it here. Invoices keep their numbering.</p>
        <div class="row">
            <div><label for="renew_otp">One-time password</label><input id="renew_otp" name="otp" inputmode="numeric" maxlength="6" autocomplete="off" required></div>
            <div><label for="renew_industry">Industry</label><input id="renew_industry" name="industry" value="Trading" required></div>
        </div>
    </fieldset>
    <p class="actions"><button class="btn ghost" type="submit">Renew certificate</button></p>
</form>

@if($unit->environment !== 'production')
<form class="card form" method="POST" action="{{ route('einvoice.restart') }}" onsubmit="return confirm('Start registration over for the next environment? The current certificate is removed and the counter restarts at 1. Documents already sent stay as they are.')">
    @csrf
    <fieldset>
        <legend>Register in the next environment</legend>
        <p class="muted">Registered in {{ $unit->environment }}. To move to simulation or production, start over: you then get a new compliance certificate there with a new one-time password. Each environment has its own counter. Not possible once registered in production.</p>
    </fieldset>
    <p class="actions"><button class="btn ghost" type="submit">Start registration over</button></p>
</form>
@endif
@endif

@if(!$unit || $unit->status !== 'active')
<form class="card form" method="POST" action="{{ route('einvoice.begin') }}" autocomplete="off">
    @csrf
    <fieldset>
        <legend>Step 1. Get the compliance certificate</legend>
        <p class="muted">In the Fatoora portal, open "Onboard new solution unit" and copy the 6-digit one-time password (valid for 1 hour). Enter it here; it is not saved.</p>
        <div class="row">
            <div><label for="environment">Environment</label>
                <select id="environment" name="environment">@foreach(['sandbox' => 'Sandbox (testing)', 'simulation' => 'Simulation', 'production' => 'Production'] as $v => $l)<option value="{{ $v }}" @selected(old('environment', 'sandbox') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="otp">One-time password</label><input id="otp" name="otp" inputmode="numeric" maxlength="6" autocomplete="off" required>@error('otp')<div class="err">{{ $message }}</div>@enderror</div>
            <div><label for="industry">Industry</label><input id="industry" name="industry" value="{{ old('industry', 'Trading') }}" required></div>
        </div>
    </fieldset>
    <p class="actions"><button class="btn" type="submit" @disabled($missing)>Get compliance certificate</button></p>
</form>
@endif

@if($unit && $unit->status === 'compliance')
<form class="card form" method="POST" action="{{ route('einvoice.check') }}">
    @csrf
    <fieldset>
        <legend>Step 2. Compliance check</legend>
        <p class="muted">Sends sample invoices and credit notes (made up for the test, nothing is saved in your books) to ZATCA and shows what it says.</p>
    </fieldset>
    <p class="actions"><button class="btn" type="submit">Run compliance check</button></p>
</form>

@if(session('results'))
<div class="card">
    <h2>ZATCA's answer</h2>
    <table><thead><tr><th>Document</th><th>Result</th><th>Messages</th></tr></thead><tbody>
    @foreach(session('results') as $r)
        <tr><td>{{ $r['label'] }}</td><td>{{ $r['status'] }}</td><td>@foreach($r['messages'] as $m)<div>{{ $m }}</div>@endforeach</td></tr>
    @endforeach
    </tbody></table>
</div>
@endif

<form class="card form" method="POST" action="{{ route('einvoice.complete') }}">
    @csrf
    <fieldset>
        <legend>Step 3. Get the production certificate</legend>
        <p class="muted">Do this once the compliance check shows no errors.</p>
    </fieldset>
    <p class="actions"><button class="btn" type="submit">Get production certificate</button></p>
</form>
@endif
@endsection
