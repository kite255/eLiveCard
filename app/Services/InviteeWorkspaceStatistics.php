<?php

namespace App\Services;

use App\Models\Invitee;
use Illuminate\Database\Eloquent\Builder;

final class InviteeWorkspaceStatistics
{
    public function summarize(Builder $query): array
    {
        $row = (clone $query)->reorder()->toBase()->selectRaw(
            "COUNT(*) AS invitees,
            COALESCE(SUM(CASE WHEN rsvp_status = ? THEN 1 ELSE 0 END), 0) AS attending,
            COALESCE(SUM(CASE WHEN rsvp_status = ? THEN 1 ELSE 0 END), 0) AS declined,
            COALESCE(SUM(CASE WHEN rsvp_status = ? THEN 1 ELSE 0 END), 0) AS maybe,
            COALESCE(SUM(CASE WHEN checked_in_count > 0 THEN 1 ELSE 0 END), 0) AS checked_in_invitees,
            COALESCE(SUM(checked_in_count), 0) AS checked_in_guests,
            COALESCE(SUM(CASE WHEN rsvp_status = ? THEN confirmed_guests ELSE 0 END), 0) AS confirmed_guests",
            [Invitee::RSVP_ATTENDING, Invitee::RSVP_NOT_ATTENDING, Invitee::RSVP_MAYBE, Invitee::RSVP_ATTENDING]
        )->first();
        $stats = array_map('intval', (array) $row);
        $stats['pending'] = max(0, $stats['invitees'] - $stats['attending'] - $stats['declined'] - $stats['maybe']);

        return $stats;
    }
}
