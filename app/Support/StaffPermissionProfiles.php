<?php

namespace App\Support;

use App\Models\User;
use App\Services\ScopedFeaturePermissionService;
use Illuminate\Support\Facades\DB;

/**
 * Presets are explicit grants, not an independent role or authorization bypass.
 * Only implemented features belong in this list.
 */
final class StaffPermissionProfiles
{
    public const PROFILES = [
        'event_manager' => ['label' => 'Event Manager (event and invitee operations)', 'scope' => 'event', 'permissions' => ['events.view', 'events.edit', 'invitees.view', 'invitees.create', 'invitees.edit', 'rsvp.view', 'reports.view']],
        'contribution_manager' => ['label' => 'Contribution Manager (initial read-only profile)', 'scope' => 'campaign', 'permissions' => ['campaigns.view', 'contributors.view']],
    ];

    public function apply(User $actor, User $target, string $key, int $scopeId): void
    {
        $profile = self::PROFILES[$key] ?? null;
        abort_unless($profile !== null, 422);
        // All-or-nothing grants; no billing, sending or system access is implied.
        DB::transaction(function () use ($actor, $target, $profile, $scopeId): void {
            User::query()->whereIn('id', [$actor->id, $target->id])->orderBy('id')->lockForUpdate()->get();
            foreach ($profile['permissions'] as $permission) {
                if (DB::table("user_{$profile['scope']}_permissions")->where('user_id', $target->id)
                    ->where('scope_id', $scopeId)->where('permission', $permission)->exists()) {
                    continue;
                }
                app(ScopedFeaturePermissionService::class)->grant($actor, $target, $profile['scope'], $scopeId, $permission);
            }
        });
    }
}
