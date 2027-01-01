<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DelegatedUserAdministration;
use App\Support\RestrictedStaffWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class UserAdministratorController extends Controller
{
    public function index(Request $request)
    {
        $this->superAdmin($request);

        return view('staff.delegation-index', [
            'users' => User::query()->whereIn('role', [DelegatedUserAdministration::ROLE, DelegatedUserAdministration::ADMIN_ROLE])->orderBy('name')->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        $actor = $this->superAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
            'role' => ['sometimes', 'required', Rule::in([DelegatedUserAdministration::ROLE, DelegatedUserAdministration::ADMIN_ROLE])],
        ]);
        $user = DB::transaction(function () use ($actor, $data) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->is_active && $actor->isSuperAdmin(), 403);
            $user = User::create($data + ['role' => DelegatedUserAdministration::ROLE, 'is_active' => true]);
            DelegatedUserAdministration::audit($actor, $user, 'administrator_created');

            return $user;
        });

        return redirect()->route('staff.delegation.edit', $user->id);
    }

    public function edit(Request $request, int $id)
    {
        $actor = $this->superAdmin($request);
        $user = $this->target($id);
        $grants = [];
        foreach (RestrictedStaffWorkspace::FEATURES as $scope => $features) {
            $table = $scope === 'event' ? 'events' : 'contribution_campaigns';
            $title = $scope === 'event' ? 'title' : 'name';
            $grants[$scope] = DB::table("user_admin_{$scope}_delegations as delegations")
                ->join($table, "$table.id", '=', 'delegations.scope_id')
                ->where('delegations.administrator_id', $id)
                ->orderBy("$table.$title")
                ->get(['delegations.scope_id', 'delegations.permission', "$table.$title as title"]);
        }

        return view('staff.delegation-edit', [
            'user' => $user, 'grants' => $grants, 'features' => RestrictedStaffWorkspace::FEATURES,
            'managementEnabled' => DelegatedUserAdministration::hasManagementAccess($user),
            'resources' => [
                'event' => DelegatedUserAdministration::resources($actor, 'event'),
                'campaign' => DelegatedUserAdministration::resources($actor, 'campaign'),
            ],
        ]);
    }

    public function grant(Request $request, int $id)
    {
        return $this->change($request, $id, true);
    }

    public function revoke(Request $request, int $id)
    {
        return $this->change($request, $id, false);
    }

    public function status(Request $request, int $id)
    {
        $actor = $this->superAdmin($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($actor, $id, $data): void {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->is_active && $actor->isSuperAdmin(), 403);
            $user = User::query()->whereIn('role', [DelegatedUserAdministration::ROLE, DelegatedUserAdministration::ADMIN_ROLE])->lockForUpdate()->findOrFail($id);
            $user->update(['is_active' => $data['is_active']]);
            DelegatedUserAdministration::audit($actor, $user, $user->is_active ? 'administrator_activated' : 'administrator_deactivated');
        });

        return back()->with('status', 'Administrator status updated.');
    }

    public function management(Request $request, int $id)
    {
        $actor = $this->superAdmin($request);
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        app(DelegatedUserAdministration::class)->setManagement($actor, $this->target($id), (bool) $data['enabled']);

        return back()->with('status', 'Staff management access updated.');
    }

    private function change(Request $request, int $id, bool $grant)
    {
        $actor = $this->superAdmin($request);
        $user = $this->target($id);
        $data = $request->validate([
            'scope' => ['required', Rule::in(array_keys(RestrictedStaffWorkspace::FEATURES))],
            'scope_id' => ['required', 'integer', 'min:1'], 'permission' => ['required', 'string'],
        ]);
        app(DelegatedUserAdministration::class)->setCeiling($actor, $user, $data['scope'], (int) $data['scope_id'], $data['permission'], $grant);

        return back()->with('status', $grant ? 'Delegation granted.' : 'Delegation revoked, including grants issued under it.');
    }

    private function superAdmin(Request $request): User
    {
        $actor = $request->user()?->fresh();
        abort_unless(config('restricted_staff.enabled') && $actor?->is_active && $actor->isSuperAdmin(), 403);

        return $actor;
    }

    private function target(int $id): User
    {
        return User::query()->whereIn('role', [DelegatedUserAdministration::ROLE, DelegatedUserAdministration::ADMIN_ROLE])->findOrFail($id);
    }
}
