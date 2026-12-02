<?php

namespace App\Services;

use App\Models\CheckIn;
use App\Models\GateOfficerLink;
use Illuminate\Support\Collection;

class GateOfficerActivityService
{
    public function forEvent(int $eventId): Collection
    {
        $totals = CheckIn::query()
            ->where('event_id', $eventId)
            ->whereNotNull('gate_officer_link_id')
            ->whereIn('status', [CheckIn::STATUS_SUCCESS, 'checked_in', 'valid', 'partial'])
            ->selectRaw('gate_officer_link_id, COUNT(DISTINCT invitee_id) AS cards, COALESCE(SUM(guests_checked_in), 0) AS guests')
            ->groupBy('gate_officer_link_id')
            ->get()->keyBy('gate_officer_link_id');

        return GateOfficerLink::query()->where('event_id', $eventId)
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'gate_name', 'revoked_at'])
            ->map(fn (GateOfficerLink $link): array => [
                'id' => $link->id,
                'name' => $link->name,
                'entrance' => $link->gate_name,
                'revoked' => $link->revoked_at !== null,
                'cards' => (int) ($totals->get($link->id)?->cards ?? 0),
                'guests' => (int) ($totals->get($link->id)?->guests ?? 0),
            ]);
    }
}
