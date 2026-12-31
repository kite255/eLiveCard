@extends('staff.layout')
@section('title', 'Manage permissions')
@section('content')
<p><a href="{{ route('staff.admin.index') }}">Back to Restricted Staff</a></p>
<h1>{{ $user->name }}</h1>
<p class="muted">{{ $user->email }} · {{ $user->is_active ? 'Active' : 'Inactive' }}</p>
<section>
    <form method="POST" action="{{ route('staff.admin.status', $user->id) }}">
        @csrf<input type="hidden" name="is_active" value="{{ $user->is_active ? 0 : 1 }}"><button>{{ $user->is_active ? 'Deactivate account' : 'Activate account' }}</button>
    </form>
</section>
@if(auth()->user()?->isSuperAdmin())
<section>
    <h2>Permission profiles</h2>
    <p class="muted">Profiles grant their listed features only. You can revoke each permission afterwards.</p>
    @foreach($profiles as $key => $profile)
    <form method="POST" action="{{ route('staff.admin.profile', $user->id) }}">
        @csrf
        <input type="hidden" name="profile" value="{{ $key }}">
        <label for="profile-{{ $key }}">{{ $profile['label'] }}</label>
        <select id="profile-{{ $key }}" name="scope_id" required><option value="">Choose {{ $profile['scope'] }}</option>@foreach($resources[$profile['scope']] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        <p><button>Apply profile</button></p>
    </form>
    @endforeach
</section>
@endif
@foreach($features as $scope => $options)
@if(count($options) && count($resources[$scope]))
<section>
    <h2>{{ $scope === 'event' ? 'Event permissions' : 'Contribution permissions' }}</h2>
    <form method="POST" action="{{ route('staff.admin.grant', $user->id) }}">
        @csrf<input type="hidden" name="scope" value="{{ $scope }}">
        <div class="grid">
            <div><label for="{{ $scope }}-resource">Assigned {{ $scope }}</label><select id="{{ $scope }}-resource" name="scope_id" required><option value="">Select {{ $scope }}</option>@foreach($resources[$scope] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
            <div><label for="{{ $scope }}-permission">Feature</label><select id="{{ $scope }}-permission" name="permission" required><option value="">Select feature</option>@foreach($options as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
            <div><label for="{{ $scope }}-expiry">Expires (optional, server time)</label><input id="{{ $scope }}-expiry" type="datetime-local" name="expires_at"></div>
        </div>
        <p><button>Grant permission</button></p>
    </form>
    <div class="scroll">
        <table><thead><tr><th>Resource</th><th>Permission</th><th>Expires</th><th>Action</th></tr></thead>
        <tbody>
            @forelse($grants[$scope] as $grant)
                <tr><td>{{ $grant->title }}</td><td>{{ $options[$grant->permission] ?? $grant->permission }}</td><td>{{ $grant->expires_at ?? 'Never' }}</td><td>
                    <form method="POST" action="{{ route('staff.admin.revoke', $user->id) }}">@csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="scope_id" value="{{ $grant->scope_id }}"><input type="hidden" name="permission" value="{{ $grant->permission }}"><button class="danger">Revoke</button></form>
                </td></tr>
            @empty<tr><td colspan="4">No permissions granted.</td></tr>@endforelse
        </tbody></table>
    </div>
</section>
@endif
@endforeach
@endsection
