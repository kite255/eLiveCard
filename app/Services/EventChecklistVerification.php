<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\CardTemplate;
use App\Models\GeneratedCard;
use Illuminate\Support\Facades\DB;

final class EventChecklistVerification
{
    private function progress(int $done, int $total): array
    {
        $done = min($done, $total);

        return [
            'status' => match (true) {
                $total === 0 => 'pending',
                $done >= $total => 'completed',
                $done > 0 => 'in_progress',
                default => 'pending',
            },
            'description' => number_format($done).' of '.
                number_format($total).' completed',
        ];
    }

    private function result(bool $complete, string $description): array
    {
        return [
            'status' => $complete ? 'completed' : 'pending',
            'description' => $description,
        ];
    }

    public function evaluate(Event $event): array
    {
        $eligible = Invitee::query()
            ->where('event_id', $event->getKey())
            ->whereIn('card_status', [
                Invitee::CARD_STATUS_ACTIVE,
                Invitee::CARD_STATUS_PENDING,
                Invitee::CARD_STATUS_USED,
            ]);

        $stats = app(InviteeWorkspaceStatistics::class)
            ->summarize(clone $eligible);

        $total = $stats['invitees'];

        $activeTypes = $event->cardTypes()
            ->where('is_active', true)
            ->count();

        $invalidTypes = (clone $eligible)
            ->whereNotExists(function ($query) use ($event) {
                $query->selectRaw('1')
                    ->from('card_types')
                    ->whereColumn('card_types.id', 'invitees.card_type_id')
                    ->where('card_types.event_id', $event->getKey())
                    ->where('card_types.is_active', true);
            })
            ->count();

        $templates = $event->cardTemplates()
            ->where('status', CardTemplate::STATUS_ACTIVE)
            ->whereNotNull('template_image')
            ->whereRaw("TRIM(template_image) <> ''")
            ->count();

        $generatedInviteeIds = DB::table('generated_cards')
            ->where('event_id', $event->getKey())
            ->whereIn('status', [
                GeneratedCard::STATUS_GENERATED,
                GeneratedCard::STATUS_SENT,
            ])
            ->whereNotNull('file_path')
            ->whereRaw("TRIM(file_path) <> ''")
            ->select('invitee_id');

        $generated = (clone $eligible)
            ->whereIn('invitees.id', $generatedInviteeIds)
            ->count();

        $tables = (clone $eligible)
            ->whereNotNull('table_number')
            ->whereRaw("TRIM(CAST(table_number AS TEXT)) <> ''")
            ->count();

        $responded = max(0, $total - $stats['pending']);

        $gateOfficers = $event->checkInOfficers()
            ->where('users.is_active', true)
            ->count();

        $gateLinks = DB::table('gate_officer_links')
            ->where('event_id', $event->getKey())
            ->whereNull('revoked_at')
            ->whereNotNull('token_hash')
            ->where('token_hash', '!=', '')
            ->count();

        $detailsComplete = filled($event->title)
            && filled($event->event_type)
            && filled($event->event_date)
            && filled($event->start_time)
            && filled($event->venue_name);

        $messaging = app(EventChecklistMessagingVerification::class)
            ->evaluate($event, clone $eligible);

        return [
            ...$messaging,
            'thank_you' => app(EventChecklistThankYouVerification::class)
                ->evaluate($event),


            'event_information' => $this->result(
                $detailsComplete,
                $detailsComplete
                    ? 'Required event details configured'
                    : 'Review event name, type, date, time and venue'
            ),

            'card_types' => [
                'status' => match (true) {
                    $activeTypes === 0 => 'pending',
                    $invalidTypes > 0 => 'needs_attention',
                    default => 'completed',
                },
                'description' => $activeTypes.' active card types; '.
                    $invalidTypes.' invitees without a valid active type',
            ],

            'card_templates' => $this->result(
                $templates > 0,
                $templates.' active templates with an image configured'
            ),

            'invitees_registered' => $this->result(
                $total > 0,
                number_format($total).' eligible invitees registered'
            ),

            'cards_generated' => $this->progress($generated, $total),

            'rsvp_responses' => $this->progress($responded, $total),

            'table_allocation' => $this->progress($tables, $total),

            'gate_accounts' => $this->result(
                ($gateOfficers + $gateLinks) > 0,
                $gateOfficers.' active gate officers; '.
                    $gateLinks.' non-revoked scanner links configured'
            ),

            'event_closed' => $this->result(
                $event->status === Event::STATUS_COMPLETED,
                $event->status === Event::STATUS_COMPLETED
                    ? 'Event explicitly marked as completed'
                    : 'Event has not been closed'
            ),
        ];
    }
}
