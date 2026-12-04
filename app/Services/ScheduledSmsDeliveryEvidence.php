<?php

namespace App\Services;

use App\Models\Invitee;
use App\Models\SmsLog;

class ScheduledSmsDeliveryEvidence
{
    public const REMINDER_TYPES = [
        'rsvp_pending_reminder',
        'attending_reminder',
        'event_day_reminder',
    ];

    /**
     * Use type-specific persisted evidence rather than shared invitee flags.
     * A pending or uncertain historical submission must be reviewed before
     * initiating another automatic or scheduled attempt.
     */
    public function hasPriorAttempt(Invitee $invitee, string $purpose): bool
    {
        if (! in_array($purpose, self::REMINDER_TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported reminder purpose.');
        }

        return SmsLog::query()
            ->where('event_id', $invitee->event_id)
            ->where('invitee_id', $invitee->id)
            ->where('sms_type', $purpose)
            ->whereIn('status', [
                'pending', 'queued', 'sending', 'accepted',
                'logged', 'sent', 'delivered', 'unknown',
            ])->exists();
    }
}
