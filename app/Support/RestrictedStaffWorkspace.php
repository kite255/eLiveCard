<?php

namespace App\Support;

use App\Models\User;
use App\Services\ScopedFeaturePermissionService;
use Illuminate\Support\Facades\DB;

/**
 * Only permissions with implemented workspace routes are assignable here.
 */
final class RestrictedStaffWorkspace
{
    public const FEATURES = [
        'event' => [
            'events.view' => 'Event details', 'invitees.view' => 'Invitees',
            'events.edit' => 'Edit event details', 'invitees.create' => 'Add invitee', 'invitees.edit' => 'Edit invitees',
            'rsvp.view' => 'RSVP responses', 'reports.view' => 'Event report',
            'billing.view' => 'Card order & billing',
            'billing.quantity.view' => 'Card order quantity',
            'billing.pricing.view' => 'Card order pricing & discount',
            'billing.payments.record' => 'Record client payment',
            'billing.payments.history' => 'Client payment history',
        ],
        'campaign' => ['campaigns.view' => 'Campaign details', 'contributors.view' => 'Contributors'],
    ];

    public const ROUTES = [
        'event' => [
            'events.view' => 'staff.event', 'invitees.view' => 'staff.invitees',
            'events.edit' => 'staff.event.edit', 'invitees.create' => 'staff.invitees.create', 'invitees.edit' => 'staff.invitees.edit-list',
            'rsvp.view' => 'staff.rsvp', 'reports.view' => 'staff.report',
            'billing.view' => 'staff.billing',
            'billing.quantity.view' => 'staff.billing.quantity',
            'billing.pricing.view' => 'staff.billing.pricing',
            'billing.payments.record' => 'staff.billing.payment',
            'billing.payments.history' => 'staff.billing.history',
        ],
        'campaign' => ['campaigns.view' => 'staff.campaign', 'contributors.view' => 'staff.contributors'],
    ];

    public static function resources(User $user): array
    {
        $resources = [];
        foreach (self::FEATURES as $scope => $features) {
            $table = $scope === 'event' ? 'events' : 'contribution_campaigns';
            $title = $scope === 'event' ? 'title' : 'name';
            $grants = DB::table("user_{$scope}_permissions as grants")
                ->join('users', 'users.id', '=', 'grants.user_id')
                ->join($table, "$table.id", '=', 'grants.scope_id')
                ->where('grants.user_id', $user->getKey())
                ->whereIn('users.role', [ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE])
                ->where('users.is_active', true)
                ->whereIn('grants.permission', array_keys($features))
                ->where(fn ($query) => $query->whereNull('grants.expires_at')->orWhere('grants.expires_at', '>', now()))
                ->orderBy("$table.$title")
                ->get(['grants.scope_id', 'grants.permission', "$table.$title as title"]);
            $orderedEventIds = $scope === 'event'
                ? DB::table('event_card_orders')->whereIn('event_id', $grants->pluck('scope_id')->unique())->pluck('event_id')->map(fn ($id) => (int) $id)->all()
                : [];
            foreach ($grants->groupBy('scope_id') as $id => $rows) {
                $links = [];
                foreach ($rows as $row) {
                    if (str_starts_with($row->permission, 'billing.') && ! in_array((int) $id, $orderedEventIds, true)) {
                        continue;
                    }
                    $links[] = [
                        'label' => $features[$row->permission],
                        'url' => route(self::ROUTES[$scope][$row->permission], ['id' => $id]),
                    ];
                }
                if ($links === []) {
                    continue;
                }
                $resources[] = ['scope' => $scope, 'title' => $rows->first()->title, 'links' => $links];
            }
        }

        return $resources;
    }
}
