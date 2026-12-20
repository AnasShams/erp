@extends('layouts.app')
@section('title', $partner->exists ? 'Edit partner' : 'New partner')
@section('content')
<h1>{{ $partner->exists ? 'Edit partner' : 'New partner' }}</h1>
<form class="card form" method="POST" action="{{ $partner->exists ? route('partners.update', $partner) : route('partners.store') }}">
    @csrf
    @if ($partner->exists) @method('PUT') @endif
    <label>Name</label><input name="name" value="{{ old('name', $partner->name) }}" required>
    @error('name')<div class="err">{{ $message }}</div>@enderror
    <label>Type</label>
    <select name="type">
        @foreach (['customer', 'supplier', 'both'] as $t)<option value="{{ $t }}" @selected(old('type', $partner->type) === $t)>{{ ucfirst($t) }}</option>@endforeach
    </select>
    <div class="row">
        <div><label>Email</label><input name="email" value="{{ old('email', $partner->email) }}">@error('email')<div class="err">{{ $message }}</div>@enderror</div>
        <div><label>Phone</label><input name="phone" value="{{ old('phone', $partner->phone) }}"></div>
    </div>
    <label>Address</label><textarea name="address" rows="3">{{ old('address', $partner->address) }}</textarea>
    <fieldset>
        <legend>E-invoicing (Saudi Arabia)</legend>
        <p class="muted">Needed on invoices to businesses. Leave empty for ordinary customers (they get a simplified invoice).</p>
        <label><input type="checkbox" name="is_business" value="1" @checked(old('is_business', $partner->is_business))> This customer is a business (tax invoice, cleared by ZATCA)</label>
        <div class="row">
            <div><label>VAT number</label><input name="vat_number" value="{{ old('vat_number', $partner->vat_number) }}" inputmode="numeric">@error('vat_number')<div class="err">{{ $message }}</div>@enderror</div>
            <div><label>Other ID type (if no VAT number)</label>
                <select name="id_scheme"><option value=""></option>
                    @foreach (['CRN' => 'Commercial registration', 'TIN' => 'Tax identification', 'NAT' => 'National ID', 'IQA' => 'Iqama', 'GCC' => 'GCC ID', 'PAS' => 'Passport', 'MOM' => 'MOMRAH licence', 'MLS' => 'MHRSD licence', 'SAG' => 'MISA licence', '700' => '700 number', 'OTH' => 'Other'] as $code => $label)<option value="{{ $code }}" @selected(old('id_scheme', $partner->id_scheme) === $code)>{{ $label }}</option>@endforeach
                </select></div>
            <div><label>ID number</label><input name="id_number" value="{{ old('id_number', $partner->id_number) }}">@error('id_number')<div class="err">{{ $message }}</div>@enderror</div>
        </div>
        <div class="row">
            <div><label>Street</label><input name="street" value="{{ old('street', $partner->street) }}"></div>
            <div><label>Building number</label><input name="building_number" value="{{ old('building_number', $partner->building_number) }}" inputmode="numeric">@error('building_number')<div class="err">{{ $message }}</div>@enderror</div>
        </div>
        <div class="row">
            <div><label>District</label><input name="district" value="{{ old('district', $partner->district) }}"></div>
            <div><label>City</label><input name="city" value="{{ old('city', $partner->city) }}"></div>
        </div>
        <div class="row">
            <div><label>Additional number (4 digits)</label><input name="additional_number" value="{{ old('additional_number', $partner->additional_number) }}" inputmode="numeric">@error('additional_number')<div class="err">{{ $message }}</div>@enderror</div>
            <div><label>Region</label><input name="region" value="{{ old('region', $partner->region) }}"></div>
            <div><label>Postal code</label><input name="postal_code" value="{{ old('postal_code', $partner->postal_code) }}" inputmode="numeric">@error('postal_code')<div class="err">{{ $message }}</div>@enderror</div>
            <div><label>Country (2 letters)</label><input name="country" value="{{ old('country', $partner->country ?? 'SA') }}" maxlength="2">@error('country')<div class="err">{{ $message }}</div>@enderror</div>
        </div>
    </fieldset>
    <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $partner->is_active))> Active</label>
    <p class="actions"><button class="btn" type="submit">Save</button><a class="btn ghost" href="{{ route('partners.index') }}">Cancel</a></p>
</form>
@endsection
