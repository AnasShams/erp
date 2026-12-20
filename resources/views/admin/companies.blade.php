@extends('layouts.app')
@section('title', 'Companies')
@section('content')
<h1>Companies</h1>

<form class="card form" method="POST" action="{{ route('companies.store') }}">
    @csrf
    <label for="company-name">New company name</label>
    <input id="company-name" name="name" value="{{ old('name') }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <p class="actions"><button class="btn" type="submit">Create company</button></p>
</form>

@foreach ($companies as $company)
    <form class="card form" method="POST" action="{{ route('companies.access', $company) }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>{{ $company->name }}: who can open it</legend>
            @foreach ($users as $u)
                <label>
                    <input type="checkbox" name="users[]" value="{{ $u->id }}"
                        @checked($company->users->contains($u)) @disabled($u->id === auth()->id())>
                    {{ $u->name }} ({{ config('erp.roles.' . $u->role) }})
                </label>
            @endforeach
        </fieldset>
        <p class="actions"><button class="btn" type="submit">Save access</button></p>
    </form>
    <form class="card form" method="POST" action="{{ route('companies.tax', $company) }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>{{ $company->name }}: VAT</legend>
            <label>VAT rate in % (0 = not registered, no VAT on new documents)</label>
            <input type="number" step="0.01" min="0" max="100" name="vat_rate" value="{{ $company->settings['vat']['rate'] ?? 0 }}" required>
            <label>VAT registration number</label>
            <input name="vat_number" value="{{ $company->settings['vat']['number'] ?? '' }}">
        </fieldset>
        <p class="actions"><button class="btn" type="submit">Save VAT</button></p>
    </form>
    <form class="card form" method="POST" action="{{ route('companies.seller', $company) }}">
        @csrf @method('PUT')
        @php $seller = $company->settings['seller'] ?? []; @endphp
        <fieldset>
            <legend>{{ $company->name }}: seller details for e-invoices</legend>
            <label>Commercial registration number (10 digits)</label><input name="crn" value="{{ $seller['crn'] ?? '' }}">
            <div class="row">
                <div><label>Street</label><input name="street" value="{{ $seller['street'] ?? '' }}"></div>
                <div><label>Building number (4 digits)</label><input name="building_number" value="{{ $seller['building_number'] ?? '' }}" inputmode="numeric"></div>
            </div>
            <div class="row">
                <div><label>District</label><input name="district" value="{{ $seller['district'] ?? '' }}"></div>
                <div><label>City</label><input name="city" value="{{ $seller['city'] ?? '' }}"></div>
                <div><label>Additional number (4 digits)</label><input name="additional_number" value="{{ $seller['additional_number'] ?? '' }}" inputmode="numeric"></div>
                <div><label>Postal code (5 digits)</label><input name="postal_code" value="{{ $seller['postal_code'] ?? '' }}" inputmode="numeric"></div>
            </div>
        </fieldset>
        <p class="actions"><button class="btn" type="submit">Save seller details</button></p>
    </form>
@endforeach
@endsection
