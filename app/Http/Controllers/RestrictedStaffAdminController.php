<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ScopedFeaturePermissionService;
use App\Support\RestrictedStaffWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;

final class RestrictedStaffAdminController extends Controller
{
    public function index(Request $request)
    {
        $this->admin($request);

        return view('staff.admin', [
            'users' => User::query()->where('role', ScopedFeaturePermissionService::ROLE)->orderBy('name')->paginate(25),
        ]);
    }

    public function create(Request $request)
    {
        $this->admin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
        ]);
        $user = User::create($data + ['role' => ScopedFeaturePermissionService::ROLE, 'is_active' => true]);

        return redirect()->route('staff.admin.edit', $user->id);
    }

    public function edit(Request $request, int $id)
    {
        $this->admin($request);
        $user = $this->target($id);
        $grants = [];
        foreach (RestrictedStaffWorkspace::FEATURES as $scope => $features) {
            $table = $scope === 'event' ? 'events' : 'contribution_campaigns';
            $title = $scope === 'event' ? 'title' : 'name';
            $grants[$scope] = DB::table("user_{$scope}_permissions as grants")
                ->join($table, "$table.id", '=', 'grants.scope_id')
                ->where('grants.user_id', $user->id)
                ->orderBy("$table.$title")
                ->get(['grants.scope_id', 'grants.permission', 'grants.expires_at', "$table.$title as title"]);
        }

        return view('staff.permissions', [
            'user' => $user, 'grants' => $grants,
            'features' => RestrictedStaffWorkspace::FEATURES,
            'resources' => [
                'event' => DB::table('events')->orderBy('title')->pluck('title', 'id'),
                'campaign' => DB::table('contribution_campaigns')->orderBy('name')->pluck('name', 'id'),
            ],
        ]);
    }

    public function grant(Request $request, int $id)
    {
        $actor = $this->admin($request);
        $user = $this->target($id);
        $data = $request->validate([
            'scope' => ['required', Rule::in(array_keys(RestrictedStaffWorkspace::FEATURES))],
            'scope_id' => ['required', 'integer', 'min:1'],
            'permission' => ['required', 'string'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        abort_unless(isset(RestrictedStaffWorkspace::FEATURES[$data['scope']][$data['permission']]), 422);
        app(ScopedFeaturePermissionService::class)->grant(
            $actor, $user, $data['scope'], (int) $data['scope_id'], $data['permission'],
            empty($data['expires_at']) ? null : Carbon::parse($data['expires_at'])
        );

        return back()->with('status', 'Permission granted.');
    }

    public function revoke(Request $request, int $id)
    {
        $actor = $this->admin($request);
        $user = $this->target($id);
        $data = $request->validate([
            'scope' => ['required', Rule::in(array_keys(RestrictedStaffWorkspace::FEATURES))],
            'scope_id' => ['required', 'integer', 'min:1'],
            'permission' => ['required', 'string'],
        ]);
        app(ScopedFeaturePermissionService::class)->revoke($actor, $user, $data['scope'], (int) $data['scope_id'], $data['permission']);

        return back()->with('status', 'Permission revoked.');
    }

    public function status(Request $request, int $id)
    {
        $this->admin($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $this->target($id)->update(['is_active' => $data['is_active']]);

        return back()->with('status', 'Account status updated.');
    }

    private function admin(Request $request): User
    {
        $actor = $request->user()?->fresh();
        abort_unless(config('restricted_staff.enabled') && $actor?->is_active && $actor->isSuperAdmin(), 403);

        return $actor;
    }

    private function target(int $id): User
    {
        return User::query()->where('role', ScopedFeaturePermissionService::ROLE)->findOrFail($id);
    }
}
