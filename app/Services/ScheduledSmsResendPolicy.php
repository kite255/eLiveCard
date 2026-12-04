<?php

namespace App\Services;

use App\Models\Invitee;
use App\Models\SmsLog;

/**
 * Fail closed on ambiguous legacy failures. A resend must refer to the latest
 * typed delivery record, not an invitee's shared SMS status.
 */
class ScheduledSmsResendPolicy
{
    public const TERMINAL = ['sent', 'delivered', 'rejected', 'undelivered', 'expired'];

    public function candidate(Invitee $invitee, string $purpose): ?SmsLog
    {
        if (! in_array($purpose, [...ScheduledSmsDeliveryEvidence::REMINDER_TYPES, 'thank_you'], true)) {
            return null;
        }

        $types = $purpose === 'thank_you' ? ['thank_you', 'thank_you_sms'] : [$purpose];
        $logs = SmsLog::query()->where('event_id', $invitee->event_id)
            ->where('invitee_id', $invitee->id)->whereIn('sms_type', $types);

        // A historical unresolved attempt blocks even if a later log exists.
        if ((clone $logs)->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', [...self::TERMINAL, 'logged']))->exists()) {
            return null;
        }

        $latest = $logs->orderByDesc('id')->first();

        if (! $latest || ! in_array($latest->status, self::TERMINAL, true)) {
            return null;
        }

        $sms = app(SmsService::class);
        if (! $sms->isTanzanianMobileNumber($latest->phone)
            || ! $sms->isTanzanianMobileNumber($invitee->phone)
            || $sms->formatPhone($latest->phone) !== $sms->formatPhone($invitee->phone)) {
            return null;
        }

        return $latest;
    }
}
