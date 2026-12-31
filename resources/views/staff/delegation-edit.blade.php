@extends('staff.layout')
@section('title', 'Manage delegation')
@section('content')
<p><a href="{{ route('staff.delegation.index') }}">Back to User Administrators</a></p>
<h1>{{ $user->name }}</h1><p class="muted">{{ $user->email }} · {{ $user->is_active ? 'Active' : 'Inactive' }}</p>
<section>
<form method="POST" action="{{ route('staff.delegation.status', $user->id) }}">@csrf<input type="hidden" name="is_active" value="{{ $user->is_active ? 0 : 1 }}"><button>{{ $user->is_active ? 'Deactivate administrator' : 'Activate administrator' }}</button></form>
</section>
@foreach($features as $scope => $options)
<section>
<h2>{{ $scope === 'event' ? 'Event delegation' : 'Contribution delegation' }}</h2>
<form method="POST" action="{{ route('staff.delegation.grant', $user->id) }}">@csrf
    <input type="hidden" name="scope" value="{{ $scope }}">
    <div class="grid">
        <div><label for="{{ $scope }}-resource">Authorized {{ $scope }}</label><select id="{{ $scope }}-resource" name="scope_id" required><option value="">Choose {{ $scope }}</option>@foreach($resources[$scope] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
        <div><label for="{{ $scope }}-permission">Permission they may delegate</label><select id="{{ $scope }}-permission" name="permission" required><option value="">Choose permission</option>@foreach($options as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
    </div>
    <p><button>Allow delegation</button></p>
</form>
<div class="scroll"><table><thead><tr><th>Resource</th><th>Delegable permission</th><th>Action</th></tr></thead><tbody>
@forelse($grants[$scope] as $grant)
<tr><td>{{ $grant->title }}</td><td>{{ $options[$grant->permission] ?? $grant->permission }}</td><td><form method="POST" action="{{ route('staff.delegation.revoke', $user->id) }}">@csrf<input type="hidden" name="scope" value="{{ $scope }}"><input type="hidden" name="scope_id" value="{{ $grant->scope_id }}"><input type="hidden" name="permission" value="{{ $grant->permission }}"><button class="danger">Revoke delegation</button></form></td></tr>
@empty<tr><td colspan="3">No delegated permissions.</td></tr>@endforelse
</tbody></table></div>
</section>
@endforeach
@endsection
