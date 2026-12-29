<?php

namespace App\Support;

use App\Models\ContributionCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ContributionAccess
{
    public const VIEW = 'view';
    public const SETTINGS = 'settings';
    public const RECIPIENTS = 'recipients';
    public const PLEDGES = 'pledges';
    public const LINKS = 'links';
    public const CARDS = 'cards';
    public const COMMUNICATION = 'communication';
    public const FINANCE_VIEW = 'finance_view';
    public const BACKUP = 'backup';
    public const PAYMENTS = 'payments';
    public const COMMITTEE = 'committee';
    public const REVERSE = 'reverse';
    public const DELETE = 'delete';

    public static function roles(): array
    {
        return ['manager' => 'Campaign Manager', 'treasurer' => 'Treasurer', 'secretary' => 'Secretary',
            'communication' => 'Communication Officer', 'viewer' => 'Report Viewer'];
    }

    private static function capabilities(): array
    {
        return [
            'manager' => [self::VIEW, self::SETTINGS, self::RECIPIENTS, self::PLEDGES, self::LINKS, self::CARDS, self::COMMUNICATION, self::FINANCE_VIEW, self::PAYMENTS, self::BACKUP],
            'treasurer' => [self::VIEW, self::FINANCE_VIEW, self::PAYMENTS],
            'secretary' => [self::VIEW, self::RECIPIENTS, self::PLEDGES, self::LINKS],
            'communication' => [self::VIEW, self::CARDS, self::LINKS, self::COMMUNICATION],
            'viewer' => [self::VIEW, self::FINANCE_VIEW],
        ];
    }

    public static function eligible(?User $user): bool
    {
        return (bool) ($user && $user->is_active && $user->hasAnyRole([
            User::ROLE_SUPER_ADMIN, User::ROLE_EVENT_ADMIN, User::ROLE_CONTRIBUTION_MANAGER, User::ROLE_CONTRIBUTION_STAFF,
        ]));
    }

    public static function canCreate(?User $user): bool
    {
        return self::eligible($user) && $user->hasAnyRole([
            User::ROLE_SUPER_ADMIN, User::ROLE_EVENT_ADMIN, User::ROLE_CONTRIBUTION_MANAGER,
        ]);
    }

    public static function owner(ContributionCampaign $campaign, ?User $user): bool
    {
        return self::eligible($user) && ($user->isSuperAdmin()
            || (self::canCreate($user) && $campaign->created_by === $user->id)
            || ($user->isEventAdmin() && $campaign->event && $user->ownsEvent($campaign->event)));
    }

    public static function allows(ContributionCampaign $campaign, ?User $user, string $capability): bool
    {
        if (! self::eligible($user)) {
            return false;
        }
        if (self::owner($campaign, $user)) {
            return true;
        }
        if (in_array($capability, [self::COMMITTEE, self::REVERSE], true)) {
            return false;
        }
        if ($user->isEventAdmin() && $campaign->event && $user->canManageEvent($campaign->event)) {
            return true;
        }

        $role = $campaign->committee()->where('user_id', $user->id)->where('is_active', true)->value('role');

        return in_array($capability, self::capabilities()[$role] ?? [], true);
    }

    public static function scope(Builder $query, ?User $user, string $capability = self::VIEW): Builder
    {
        if (! self::eligible($user)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isSuperAdmin()) {
            return $query;
        }

        $roles = array_keys(array_filter(self::capabilities(), fn (array $capabilities): bool => in_array($capability, $capabilities, true)));

        return $query->where(function (Builder $campaigns) use ($user, $roles, $capability): void {
            $campaigns->whereRaw('1 = 0');
            if (self::canCreate($user)) {
                $campaigns->orWhere('contribution_campaigns.created_by', $user->id);
            }
            if ($user->isEventAdmin()) {
                $campaigns->orWhereHas('event', function (Builder $events) use ($user, $capability): void {
                    $events->where('user_id', $user->id);
                    if (! in_array($capability, [self::COMMITTEE, self::REVERSE], true)) {
                        $events->orWhereHas('assignedUsers', fn (Builder $assigned) => $assigned->where('users.id', $user->id)
                            ->where('event_user.role', User::ROLE_EVENT_ADMIN)->where('event_user.is_active', true));
                    }
                });
            }
            if ($roles !== []) {
                $campaigns->orWhereHas('committee', fn (Builder $members) => $members->where('user_id', $user->id)
                    ->where('is_active', true)->whereIn('role', $roles));
            }
        });
    }
}
