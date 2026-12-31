<?php

namespace App\Services;

use App\Models\User;
use App\Support\ScopedFeaturePermissions;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Storage and authorization primitives for the future restricted staff role.
 * Deliberately not connected to any panel, route or existing role.
 */
final class ScopedFeaturePermissionService
{
    public const ROLE = 'restricted_staff';

    public function allows(User $user, string $scope, int $scopeId, string $permission): bool
    {
        if (! $user->exists || $scopeId <= 0 || ! ScopedFeaturePermissions::accepts($scope, $permission)) {
            return false;
        }

        // Resolve current account state and expiry, not a cached permission list.
        return DB::table($this->table($scope))
            ->join('users', 'users.id', '=', $this->table($scope).'.user_id')
            ->where($this->table($scope).'.user_id', $user->getKey())
            ->whereIn('users.role', [self::ROLE, DelegatedUserAdministration::ADMIN_ROLE])
            ->where('users.is_active', true)
            ->where('scope_id', $scopeId)
            ->where('permission', $permission)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }

    public function grant(User $actor, User $user, string $scope, int $scopeId, string $permission, ?DateTimeInterface $expiresAt = null): void
    {
        DB::transaction(function () use ($actor, $user, $scope, $scopeId, $permission, $expiresAt): void {
            $this->authorizeChange($actor, $user, $scope, $scopeId, $permission);
            abort_if($expiresAt !== null && $expiresAt <= now(), 422, 'Expiry must be in the future.');

            DB::table($this->table($scope))->upsert([[
                'user_id' => $user->getKey(),
                'scope_id' => $scopeId,
                'permission' => $permission,
                'expires_at' => $expiresAt,
                'granted_by' => $actor->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['user_id', 'scope_id', 'permission'], ['expires_at', 'granted_by', 'updated_at']);

            $this->audit($actor, $user, $scope, $scopeId, $permission, 'grant', $expiresAt);
        });
    }

    public function revoke(User $actor, User $user, string $scope, int $scopeId, string $permission): void
    {
        DB::transaction(function () use ($actor, $user, $scope, $scopeId, $permission): void {
            $this->authorizeChange($actor, $user, $scope, $scopeId, $permission);
            $removed = DB::table($this->table($scope))
                ->where('user_id', $user->getKey())
                ->where('scope_id', $scopeId)
                ->where('permission', $permission)
                ->delete();

            if ($removed) {
                $this->audit($actor, $user, $scope, $scopeId, $permission, 'revoke', null);
            }
        });
    }

    private function authorizeChange(User $actor, User $user, string $scope, int $scopeId, string $permission): void
    {
        abort_unless($actor->exists && $user->exists && $actor->getKey() !== $user->getKey(), 403);
        // Lock accounts in deterministic order and verify fresh roles in the transaction.
        $accounts = User::query()->whereIn('id', [$actor->getKey(), $user->getKey()])
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $admin = $accounts->get($actor->getKey());
        $target = $accounts->get($user->getKey());
        abort_unless($admin && $target && DelegatedUserAdministration::manages($admin, $target), 403);
        abort_unless($scopeId > 0 && ScopedFeaturePermissions::accepts($scope, $permission), 422);
        if (! $admin->isSuperAdmin()) {
            abort_unless(config('restricted_staff.enabled') && DelegatedUserAdministration::canDelegate($admin, $scope, $scopeId, $permission), 403);
            $existing = DB::table($this->table($scope))->where('user_id', $target->id)->where('scope_id', $scopeId)->where('permission', $permission)->first();
            abort_if($existing && (int) $existing->granted_by !== (int) $admin->id, 403);
        }

        $resource = match ($scope) {
            'event' => 'events',
            'campaign' => 'contribution_campaigns',
        };
        abort_unless(DB::table($resource)->where('id', $scopeId)->exists(), 404);
    }

    private function table(string $scope): string
    {
        return match ($scope) {
            'event' => 'user_event_permissions',
            'campaign' => 'user_campaign_permissions',
        };
    }

    private function audit(User $actor, User $user, string $scope, int $scopeId, string $permission, string $action, ?DateTimeInterface $expiresAt): void
    {
        DB::table('user_permission_changes')->insert([
            'actor_id' => $actor->getKey(),
            'user_id' => $user->getKey(),
            'scope' => $scope,
            'scope_id' => $scopeId,
            'permission' => $permission,
            'action' => $action,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);
    }
}
