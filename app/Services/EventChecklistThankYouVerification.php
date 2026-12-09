<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\SmsLog;

final class EventChecklistThankYouVerification
{
    public function evaluate(Event $event): array
    {
        if (! $event->allowsSms('thank_you')) {
            return [
                'status' => 'not_applicable',
                'description' => 'Thank-you SMS disabled for this event.',
            ];
        }

        if ($event->status !== Event::STATUS_COMPLETED) {
            return [
                'status' => 'pending',
                'description' => 'Available after event completion.',
            ];
        }

        if ($event->thank_you_mode !== 'automatic') {
            return [
                'status' => 'pending',
                'description' => 'Manual thank-you distribution requires recipient review.',
            ];
        }

        $scope = $event->auto_thank_you_scope ?: 'checked_in';

        $query = Invitee::query()
            ->where('event_id', $event->getKey())
            ->whereIn('card_status', [
                Invitee::CARD_STATUS_ACTIVE,
                Invitee::CARD_STATUS_USED,
            ])
            ->whereNotNull('phone')
            ->where('phone', '!=', '');

        switch ($scope) {
            case 'checked_in':
                $query->where('checked_in_count', '>', 0);
                break;

            case 'attending':
                $query->where('rsvp_status', Invitee::RSVP_ATTENDING);
                break;

            case 'all_active':
                break;

            default:
                return [
                    'status' => 'needs_attention',
                    'description' => 'Unsupported thank-you recipient scope.',
                ];
        }

        $latest = SmsLog::query()
            ->select('id')
            ->whereColumn('sms_logs.event_id', 'invitees.event_id')
            ->whereColumn('sms_logs.invitee_id', 'invitees.id')
            ->whereIn('sms_type', ['thank_you', 'thank_you_sms'])
            ->orderByDesc('id')
            ->limit(1);

        $total = 0;
        $submitted = 0;
        $delivered = 0;
        $failed = 0;

        $sms = app(SmsService::class);

        $query->select(['invitees.id', 'invitees.phone'])
            ->addSelect(['latest_thank_you_id' => $latest])
            ->chunkById(500, function ($invitees) use (
                $sms, &$total, &$submitted, &$delivered, &$failed
            ) {
                $logs = SmsLog::query()
                    ->whereIn('id', $invitees->pluck('latest_thank_you_id')->filter())
                    ->get(['id', 'phone', 'status', 'provider_status'])
                    ->keyBy('id');

                foreach ($invitees as $invitee) {
                    if (! $sms->isTanzanianMobileNumber($invitee->phone)) {
                        continue;
                    }

                    $total++;

                    $log = $logs->get($invitee->latest_thank_you_id);

                    if (! $log || ! $sms->isTanzanianMobileNumber($log->phone)
                        || $sms->formatPhone($log->phone) !== $sms->formatPhone($invitee->phone)) {
                        continue;
                    }

                    $status = strtolower(trim((string) $log->status));

                    if ($log->provider_status === 'logged' || $status === 'logged') {
                        $failed++;
                        continue;
                    }

                    if (in_array($status, [
                        'sent', 'submitted', 'accepted', 'delivered',
                    ], true)) {
                        $submitted++;
                    }

                    if ($status === 'delivered') {
                        $delivered++;
                    }

                    if (in_array($status, [
                        'failed', 'rejected', 'expired', 'undelivered',
                    ], true)) {
                        $failed++;
                    }
                }
            });

        return [
            'status' => match (true) {
                $total === 0 => 'not_applicable',
                $failed > 0 => 'needs_attention',
                $submitted === $total => 'completed',
                $submitted > 0 => 'in_progress',
                default => 'pending',
            },

            'description' => number_format($submitted)
                .' of '.number_format($total).' eligible recipients submitted; '
                .number_format($delivered).' delivered; '
                .number_format($failed).' require review.',
        ];
    }
}
