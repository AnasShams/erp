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
@endforeach
@endsection
