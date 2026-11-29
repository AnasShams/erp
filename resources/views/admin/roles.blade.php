@extends('layouts.app')
@section('title', 'Roles & permissions')
@section('content')
<h1>Roles & permissions</h1>
<p class="muted">Each action belongs to one role. This table is read-only: it is defined in <code>config/erp.php</code>.</p>
<div class="card scroll"><table>
    <thead>
        <tr><th>Permission</th>@foreach ($roles as $label)<th>{{ $label }}</th>@endforeach</tr>
    </thead>
    <tbody>
    @foreach ($labels as $permission => $label)
        <tr>
            <td>{{ $label }} <span class="muted">({{ $permission }})</span></td>
            @foreach ($roles as $role => $roleLabel)
                <td>{{ in_array($permission, $permissions[$role] ?? [], true) ? 'Yes' : '' }}</td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table></div>
@endsection
