@extends('layouts.app')
@section('title', __('Companies'))
@section('content')
<h1>{{ __('Companies') }}</h1>

<form class="card form" method="POST" action="{{ route('companies.store') }}">
    @csrf
    <label for="company-name">{{ __('New company name') }}</label>
    <input id="company-name" name="name" value="{{ old('name') }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <p class="actions"><button class="btn" type="submit">{{ __('Create company') }}</button></p>
</form>

@foreach ($companies as $company)
    <form class="card form" method="POST" action="{{ route('companies.access', $company) }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>{{ __(':name: who can open it', ['name' => $company->name]) }}</legend>
            @foreach ($users as $u)
                <label>
                    <input type="checkbox" name="users[]" value="{{ $u->id }}"
                        @checked($company->users->contains($u)) @disabled($u->id === auth()->id())>
                    {{ $u->name }} ({{ __(config('erp.roles.' . $u->role)) }})
                </label>
            @endforeach
        </fieldset>
        <p class="actions"><button class="btn" type="submit">{{ __('Save access') }}</button></p>
    </form>
    <form class="card form" method="POST" action="{{ route('companies.tax', $company) }}">
        @csrf @method('PUT')
        <fieldset>
            <legend>{{ __(':name: VAT', ['name' => $company->name]) }}</legend>
            <label>{{ __('VAT rate in % (0 = not registered, no VAT on new documents)') }}</label>
            <input type="number" step="0.01" min="0" max="100" name="vat_rate" value="{{ $company->settings['vat']['rate'] ?? 0 }}" required>
            <label>{{ __('VAT registration number') }}</label>
            <input name="vat_number" value="{{ $company->settings['vat']['number'] ?? '' }}">
        </fieldset>
        <p class="actions"><button class="btn" type="submit">{{ __('Save VAT') }}</button></p>
    </form>
    <form class="card form" method="POST" action="{{ route('companies.seller', $company) }}">
        @csrf @method('PUT')
        @php $seller = $company->settings['seller'] ?? []; @endphp
        <fieldset>
            <legend>{{ __(':name: seller details for e-invoices', ['name' => $company->name]) }}</legend>
            <label>{{ __('Commercial registration number (10 digits)') }}</label><input name="crn" value="{{ $seller['crn'] ?? '' }}">
            <div class="row">
                <div><label>{{ __('Street') }}</label><input name="street" value="{{ $seller['street'] ?? '' }}"></div>
                <div><label>{{ __('Building number (4 digits)') }}</label><input name="building_number" value="{{ $seller['building_number'] ?? '' }}" inputmode="numeric"></div>
            </div>
            <div class="row">
                <div><label>{{ __('District') }}</label><input name="district" value="{{ $seller['district'] ?? '' }}"></div>
                <div><label>{{ __('City') }}</label><input name="city" value="{{ $seller['city'] ?? '' }}"></div>
                <div><label>{{ __('Additional number (4 digits)') }}</label><input name="additional_number" value="{{ $seller['additional_number'] ?? '' }}" inputmode="numeric"></div>
                <div><label>{{ __('Postal code (5 digits)') }}</label><input name="postal_code" value="{{ $seller['postal_code'] ?? '' }}" inputmode="numeric"></div>
            </div>
        </fieldset>
        <p class="actions"><button class="btn" type="submit">{{ __('Save seller details') }}</button></p>
    </form>
@endforeach
@endsection
