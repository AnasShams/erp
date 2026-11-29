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
    <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $partner->is_active))> Active</label>
    <p class="actions"><button class="btn" type="submit">Save</button><a class="btn ghost" href="{{ route('partners.index') }}">Cancel</a></p>
</form>
@endsection
