@extends('staff.layout')
@section('title', 'Restricted Staff')
@section('content')
@if(auth()->user()?->isSuperAdmin())
<p class="links"><a href="{{ url('/admin/users') }}">Back to Users</a><a href="{{ route('staff.delegation.index') }}">Administrators</a></p>
@elseif(auth()->user()?->role === \App\Services\DelegatedUserAdministration::ADMIN_ROLE)
<p><a href="{{ route('staff.home') }}">My workspace</a></p>
@endif
<h1>Restricted Staff</h1>
<section>
    <h2>Create account</h2>
    <form method="POST" action="{{ route('staff.admin.create') }}">
        @csrf
        <div class="grid">
            <div><label for="name">Full name</label><input id="name" name="name" value="{{ old('name') }}" required></div>
            <div><label for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email') }}" required></div>
            <div><label for="password">Password (minimum 12 characters)</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required></div>
            <div><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" autocomplete="new-password" type="password" required></div>
        </div>
        <p><button>Create restricted account</button></p>
    </form>
</section>
<section class="scroll">
    <h2>Staff accounts</h2>
    <table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Access</th></tr></thead>
    <tbody>@forelse($users as $user)<tr><td>{{ $user->name }}</td><td>{{ $user->email }}</td><td>{{ $user->role === 'platform_admin' ? 'Admin' : 'Restricted Staff' }}</td><td>{{ $user->is_active ? 'Active' : 'Inactive' }}</td><td><a href="{{ route('staff.admin.edit', $user->id) }}">Manage permissions</a></td></tr>@empty<tr><td colspan="5">No restricted staff accounts.</td></tr>@endforelse</tbody></table>
    @if($users->hasPages())<p class="links">@if($users->previousPageUrl())<a href="{{ $users->previousPageUrl() }}">Previous</a>@endif @if($users->nextPageUrl())<a href="{{ $users->nextPageUrl() }}">Next</a>@endif</p>@endif
</section>
@endsection
