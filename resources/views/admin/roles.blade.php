@extends('layouts.app')
@section('title', __('Roles & permissions'))
@section('content')
<h1>{{ __('Roles & permissions') }}</h1>
<p class="muted">{{ __('Each action belongs to one role. This table is read-only: it is defined in') }} <code>config/erp.php</code>.</p>
<div class="card scroll"><table>
    <thead>
        <tr><th>{{ __('Permission') }}</th>@foreach ($roles as $label)<th>{{ __($label) }}</th>@endforeach</tr>
    </thead>
    <tbody>
    @foreach ($labels as $permission => $label)
        <tr>
            <td>{{ __($label) }} <span class="muted">({{ $permission }})</span></td>
            @foreach ($roles as $role => $roleLabel)
                <td>{{ in_array($permission, $permissions[$role] ?? [], true) ? __('Yes') : '' }}</td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table></div>
@endsection
