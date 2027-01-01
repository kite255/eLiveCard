@extends('staff.layout')
@section('title', 'Administrators')
@section('content')
<p><a href="{{ route('staff.admin.index') }}">Back to Restricted Staff</a></p>
<h1>Administrators</h1>
<section><h2>Create administrator</h2>
<form method="POST" action="{{ route('staff.delegation.create') }}">
    @csrf
    <div class="grid">
        <div><label for="role">Account type</label><select id="role" name="role"><option value="user_administrator">User Administrator</option><option value="platform_admin">Admin</option></select></div>
        <div><label for="name">Name</label><input id="name" name="name" required value="{{ old('name') }}"></div>
        <div><label for="email">Email</label><input id="email" name="email" type="email" required value="{{ old('email') }}"></div>
        <div><label for="password">Password (12+ characters)</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required></div>
        <div><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
    </div>
    <p><button>Create administrator</button></p>
</form></section>
<section class="scroll"><h2>Administrators</h2>
<table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Delegation</th></tr></thead>
<tbody>@forelse($users as $user)<tr><td>{{ $user->name }}</td><td>{{ $user->email }}</td><td>{{ $user->role === 'platform_admin' ? 'Admin' : 'User Administrator' }}</td><td>{{ $user->is_active ? 'Active' : 'Inactive' }}</td><td><a href="{{ route('staff.delegation.edit', $user->id) }}">Manage delegation</a></td></tr>@empty<tr><td colspan="5">No Administrators.</td></tr>@endforelse</tbody></table>
@if($users->hasPages())<p class="links">@if($users->previousPageUrl())<a href="{{ $users->previousPageUrl() }}">Previous</a>@endif @if($users->nextPageUrl())<a href="{{ $users->nextPageUrl() }}">Next</a>@endif</p>@endif
</section>
@endsection
