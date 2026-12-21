@extends('layouts.app')
@section('title', __('Partners'))
@section('content')
<div class="bar"><h1>{{ __('Customers & suppliers') }}</h1>@can('partner.manage')<a class="btn" href="{{ route('partners.create') }}">{{ __('New partner') }}</a>@endcan</div>
<form class="filters" method="GET">
    <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search name') }}">
    <select name="type" onchange="this.form.submit()">
        <option value="">{{ __('All types') }}</option>
        @foreach (['customer', 'supplier', 'both'] as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ __(ucfirst($t)) }}</option>@endforeach
    </select>
    <button class="btn ghost" type="submit">{{ __('Filter') }}</button>
</form>
<div class="card scroll"><table>
    <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Type') }}</th><th>{{ __('Email') }}</th><th>{{ __('Phone') }}</th><th>{{ __('Active') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($partners as $p)
        <tr>
            <td>{{ $p->name }}</td><td>{{ __(ucfirst($p->type)) }}</td><td>{{ $p->email }}</td><td>{{ $p->phone }}</td>
            <td>{{ $p->is_active ? __('Yes') : 'No' }}</td>
            <td class="actions">
                @can('partner.manage')
                <a class="btn ghost sm" href="{{ route('partners.edit', $p) }}">{{ __('Edit') }}</a>
                <form method="POST" action="{{ route('partners.destroy', $p) }}" onsubmit="return confirm(@js(__('Delete this partner?')))">@csrf @method('DELETE')<button class="btn danger sm">{{ __('Delete') }}</button></form>
                @endcan
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('No partners found.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $partners->links() }}
@endsection
