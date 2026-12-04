<?php

namespace App\Services;

use App\Models\Invitee;
use App\Models\SmsLog;
use Illuminate\Support\Facades\DB;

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

    /**
     * Claim before contacting the provider. Keep the claim even if the
     * outcome is ambiguous: a second submission may charge twice.
     */
    public function claim(Invitee $invitee, string $purpose): bool
    {
        if ($this->hasPriorAttempt($invitee, $purpose)) {
            return false;
        }

        return DB::table('event_reminder_sms_claims')->insertOrIgnore([
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'purpose' => $purpose,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function claimThankYou(Invitee $invitee): bool
    {
        if (SmsLog::query()->where('event_id', $invitee->event_id)
            ->where('invitee_id', $invitee->id)
            ->whereIn('sms_type', ['thank_you', 'thank_you_sms'])
            ->whereIn('status', ['pending', 'queued', 'sending', 'accepted', 'logged', 'sent', 'delivered', 'unknown'])
            ->exists()) {
            return false;
        }

        return DB::table('automatic_thank_you_sends')->insertOrIgnore([
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'channel' => 'sms',
            'status' => 'attempted',
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function finishThankYou(Invitee $invitee, array $result): void
    {
        DB::table('automatic_thank_you_sends')->where('event_id', $invitee->event_id)
            ->where('invitee_id', $invitee->id)->where('channel', 'sms')
            ->update([
                'status' => ($result['success'] ?? false) && ($result['status'] ?? '') !== 'logged' ? 'sent' : 'failed',
                'error' => ($result['success'] ?? false) && ($result['status'] ?? '') !== 'logged'
                    ? null : 'No confirmed provider submission; review before retry.',
                'updated_at' => now(),
            ]);
    }
}
