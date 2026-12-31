<?php

namespace App\Services;

use App\Models\User;
use App\Support\RestrictedStaffWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class DelegatedUserAdministration
{
    public const ROLE = 'user_administrator';
    public const ADMIN_ROLE = 'platform_admin';

    public static function isAdministrator(?User $actor): bool
    {
        return (bool) ($actor?->is_active && ($actor->isSuperAdmin() || $actor->role === self::ROLE || ($actor->role === self::ADMIN_ROLE && self::hasManagementAccess($actor))));
    }

    public static function hasManagementAccess(User $actor): bool
    {
        return $actor->role === self::ADMIN_ROLE && DB::table('platform_admin_staff_access')->where('user_id', $actor->id)->exists();
    }

    public function setManagement(User $actor, User $target, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $target, $enabled): void {
            $accounts = User::query()->whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts->get($actor->id);
            $target = $accounts->get($target->id);
            abort_unless($actor?->is_active && $actor->isSuperAdmin() && $target?->role === self::ADMIN_ROLE, 403);
            if ($enabled) {
                DB::table('platform_admin_staff_access')->upsert([['user_id' => $target->id, 'granted_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['granted_by', 'updated_at']);
            } else {
                DB::table('platform_admin_staff_access')->where('user_id', $target->id)->delete();
            }
            self::audit($actor, $target, $enabled ? 'management_granted' : 'management_revoked');
        });
    }

    public static function staffQuery(User $actor): Builder
    {
        abort_unless(self::isAdministrator($actor), 403);
        $query = User::query()->whereIn('role', $actor->isSuperAdmin() ? [ScopedFeaturePermissionService::ROLE, self::ADMIN_ROLE] : [ScopedFeaturePermissionService::ROLE]);

        if (! $actor->isSuperAdmin()) {
            $query->whereIn('users.id', DB::table('delegated_staff_accounts')->where('administrator_id', $actor->id)->select('staff_id'));
        }

        return $query;
    }

    public static function manages(User $actor, User $target): bool
    {
        return self::isAdministrator($actor) && in_array($target->role, $actor->isSuperAdmin() ? [ScopedFeaturePermissionService::ROLE, self::ADMIN_ROLE] : [ScopedFeaturePermissionService::ROLE], true)
            && $actor->id !== $target->id
            && ($actor->isSuperAdmin() || DB::table('delegated_staff_accounts')
                ->where('administrator_id', $actor->id)->where('staff_id', $target->id)->exists());
    }

    public static function canDelegate(User $actor, string $scope, int $scopeId, string $permission): bool
    {
        if (! self::isAdministrator($actor) || ! isset(RestrictedStaffWorkspace::FEATURES[$scope][$permission])) {
            return false;
        }

        return $actor->isSuperAdmin() || DB::table(self::table($scope))
            ->where('administrator_id', $actor->id)->where('scope_id', $scopeId)->where('permission', $permission)->exists();
    }

    public static function resources(User $actor, string $scope): array
    {
        $resource = match ($scope) { 'event' => 'events', 'campaign' => 'contribution_campaigns' };
        $title = $scope === 'event' ? 'title' : 'name';
        $query = DB::table($resource);
        if (! $actor->isSuperAdmin()) {
            $query->whereIn('id', DB::table(self::table($scope))->where('administrator_id', $actor->id)->select('scope_id'));
        }

        return $query->orderBy($title)->pluck($title, 'id')->all();
    }

    public static function features(User $actor): array
    {
        $features = RestrictedStaffWorkspace::FEATURES;
        if (! $actor->isSuperAdmin()) {
            foreach ($features as $scope => $options) {
                $keys = DB::table(self::table($scope))->where('administrator_id', $actor->id)->distinct()->pluck('permission')->all();
                $features[$scope] = array_intersect_key($options, array_flip($keys));
            }
        }

        return $features;
    }

    public function createStaff(User $actor, array $data): User
    {
        return DB::transaction(function () use ($actor, $data): User {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(self::isAdministrator($actor) && ($actor->isSuperAdmin() || config('restricted_staff.enabled')), 403);
            $staff = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
                'role' => ScopedFeaturePermissionService::ROLE, 'is_active' => true,
            ]);
            if (! $actor->isSuperAdmin()) {
                DB::table('delegated_staff_accounts')->insert([
                    'administrator_id' => $actor->id, 'staff_id' => $staff->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            self::audit($actor, $staff, 'staff_created');

            return $staff;
        });
    }

    public function status(User $actor, User $target, bool $active): void
    {
        DB::transaction(function () use ($actor, $target, $active): void {
            $users = User::query()->whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $users->get($actor->id);
            $target = $users->get($target->id);
            abort_unless($actor && $target && self::manages($actor, $target) && ($actor->isSuperAdmin() || config('restricted_staff.enabled')), 403);
            $mapping = DB::table('delegated_staff_accounts')->where('staff_id', $target->id)->first();
            if (! $actor->isSuperAdmin() && $active && ! $target->is_active) {
                abort_unless((int) $mapping?->deactivated_by === (int) $actor->id, 403);
            }
            if (! $actor->isSuperAdmin() && (bool) $target->is_active === $active) {
                return;
            }
            $target->update(['is_active' => $active]);
            if ($mapping) {
                DB::table('delegated_staff_accounts')->where('staff_id', $target->id)->update([
                    'deactivated_by' => $active ? null : $actor->id, 'updated_at' => now(),
                ]);
            }
            self::audit($actor, $target, $active ? 'staff_activated' : 'staff_deactivated');
        });
    }

    public function setCeiling(User $actor, User $administrator, string $scope, int $scopeId, string $permission, bool $grant): void
    {
        DB::transaction(function () use ($actor, $administrator, $scope, $scopeId, $permission, $grant): void {
            $accounts = User::query()->whereIn('id', [$actor->id, $administrator->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $accounts->get($actor->id);
            $administrator = $accounts->get($administrator->id);
            abort_unless($actor?->is_active && $actor->isSuperAdmin() && in_array($administrator?->role, [self::ROLE, self::ADMIN_ROLE], true), 403);
            abort_unless(isset(RestrictedStaffWorkspace::FEATURES[$scope][$permission]), 422);
            abort_unless(array_key_exists($scopeId, self::resources($actor, $scope)), 404);
            $identity = ['administrator_id' => $administrator->id, 'scope_id' => $scopeId, 'permission' => $permission];
            if ($grant) {
                DB::table(self::table($scope))->upsert([$identity + ['created_at' => now(), 'updated_at' => now()]], array_keys($identity), ['updated_at']);
            } else {
                DB::table(self::table($scope))->where($identity)->delete();
                // Revoke access that this administrator directly granted under this ceiling.
                $grants = DB::table("user_{$scope}_permissions")->where('granted_by', $administrator->id)
                    ->where('scope_id', $scopeId)->where('permission', $permission);
                foreach ((clone $grants)->get(['user_id']) as $row) {
                    DB::table('user_permission_changes')->insert([
                        'actor_id' => $actor->id, 'user_id' => $row->user_id, 'scope' => $scope,
                        'scope_id' => $scopeId, 'permission' => $permission, 'action' => 'revoke',
                        'expires_at' => null, 'created_at' => now(),
                    ]);
                }
                $grants->delete();
            }
            self::audit($actor, $administrator, $grant ? 'ceiling_granted' : 'ceiling_revoked', $identity);
        });
    }

    public static function audit(User $actor, User $target, string $action, array $details = []): void
    {
        DB::table('user_administration_changes')->insert([
            'actor_id' => $actor->id, 'target_id' => $target->id, 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }

    private static function table(string $scope): string
    {
        return match ($scope) { 'event' => 'user_admin_event_delegations', 'campaign' => 'user_admin_campaign_delegations' };
    }
}
