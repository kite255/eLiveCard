<?php

namespace App\Services;

use App\Models\Invitee;
use App\Models\ScheduledEventSms;
use App\Models\ScheduledEventSmsRecipient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduledSmsResendAuthorization
{
    public function __construct(private ScheduledSmsResendPolicy $policy, private SmsService $sms)
    {
    }

    /**
     * Reserve a single explicit resend for a pending recipient. The unique
     * prior-log constraint is authoritative across concurrent campaigns.
     * No provider request is made here.
     */
    public function reserve(User $actor, ScheduledEventSmsRecipient $recipient, string $reason, bool $confirmed): int
    {
        abort_unless(config('scheduled_sms.enabled', false), 403);
        $reason = trim($reason) ?: 'Manual SMS resend confirmed by administrator.';
        if (! $confirmed || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['resend_reason' => 'Confirm additional SMS charges and use a reason of at most 500 characters.']);
        }

        return DB::transaction(function () use ($actor, $recipient, $reason): int {
            $schedule = ScheduledEventSms::query()->lockForUpdate()->findOrFail($recipient->schedule_id);
            $event = $schedule->event;
            $currentActor = $actor->fresh();
            abort_unless($event && $currentActor && (int) $schedule->created_by === (int) $actor->id, 403);
            app(ScheduledEventSmsService::class)->authorize($currentActor, $event);

            $current = $schedule->recipients()->lockForUpdate()->findOrFail($recipient->id);
            $invitee = app(ScheduledEventSmsService::class)->audienceQuery($event, $schedule->audience)
                ->whereKey($current->invitee_id)->first();
            if ($schedule->send_mode !== ScheduledEventSms::MODE_RESEND || $schedule->status !== 'scheduled' || $current->status !== 'pending' || ! $invitee
                || ! $this->matchesPhone($invitee, $current)) {
                throw ValidationException::withMessages(['resend_reason' => 'Recipient or campaign is no longer eligible.']);
            }

            $prior = $this->policy->candidate($invitee, $schedule->purpose);
            if (! $prior) {
                throw ValidationException::withMessages(['resend_reason' => 'No eligible prior SMS delivery record.']);
            }

            $inserted = DB::table('scheduled_sms_resend_authorizations')->insertOrIgnore([
                'prior_sms_log_id' => $prior->id,
                'recipient_id' => $current->id,
                'authorized_by' => $currentActor->id,
                'reason' => $reason,
                'status' => 'authorized',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted !== 1) {
                throw ValidationException::withMessages(['resend_reason' => 'A resend has already been authorized for this delivery record.']);
            }

            $id = (int) DB::table('scheduled_sms_resend_authorizations')->where('recipient_id', $current->id)->value('id');
            if (! AuditLogService::record('sms.resend_authorized', $invitee, $event->id,
                'Administrator explicitly authorized another SMS submission.',
                metadata: ['authorization_id' => $id, 'prior_sms_log_id' => $prior->id,
                    'schedule_id' => $schedule->id, 'purpose' => $schedule->purpose, 'reason' => $reason],
                userId: $currentActor->id)) {
                throw ValidationException::withMessages(['resend_reason' => 'Resend authorization could not be audited.']);
            }

            return $id;
        });
    }

    /**
     * Consume an authorization exactly once, before any external side effect.
     * A crash after consumption requires reconciliation, never automatic reuse.
     */
    public function consume(ScheduledEventSmsRecipient $recipient): bool
    {
        if (! config('scheduled_sms.enabled', false)) {
            return false;
        }

        return DB::transaction(function () use ($recipient): bool {
            $schedule = ScheduledEventSms::query()->lockForUpdate()->find($recipient->schedule_id);
            if (! $schedule || $schedule->send_mode !== ScheduledEventSms::MODE_RESEND || $schedule->status !== 'processing') {
                return false;
            }

            $current = $schedule->recipients()->lockForUpdate()->find($recipient->id);
            if (! $current || $current->status !== 'sending' || ! $current->invitee_id) {
                return false;
            }

            $authorization = DB::table('scheduled_sms_resend_authorizations')
                ->where('recipient_id', $current->id)->lockForUpdate()->first();
            $event = $schedule->event;
            $actor = $schedule->creator;
            if (! $authorization || $authorization->status !== 'authorized'
                || ! $actor || ! $event || (int) $authorization->authorized_by !== (int) $actor->id
                || ! $actor->canSendMessages() || ! $actor->canManageEvent($event)
                || in_array($event->status, [\App\Models\Event::STATUS_DRAFT, \App\Models\Event::STATUS_CANCELLED], true)) {
                return false;
            }

            $invitee = app(ScheduledEventSmsService::class)->audienceQuery($event, $schedule->audience)
                ->whereKey($current->invitee_id)->first();
            if (! $invitee || ! $this->matchesPhone($invitee, $current)) {
                return false;
            }

            $prior = $this->policy->candidate($invitee, $schedule->purpose);
            if (! $prior || (int) $prior->id !== (int) $authorization->prior_sms_log_id) {
                return false;
            }

            // Audit and consumption commit together. Do not release the
            // authorization when the provider outcome cannot be established.
            if (! AuditLogService::record('sms.resend_consumed', $invitee, $event->id,
                'Single-use authorization consumed before SMS submission.',
                metadata: ['authorization_id' => $authorization->id, 'prior_sms_log_id' => $prior->id,
                    'schedule_id' => $schedule->id], userId: $actor->id)) {
                return false;
            }

            return DB::table('scheduled_sms_resend_authorizations')->where('id', $authorization->id)
                ->where('status', 'authorized')->update([
                    'status' => 'consumed', 'consumed_at' => now(), 'updated_at' => now(),
                ]) === 1;
        });
    }

    private function matchesPhone(Invitee $invitee, ScheduledEventSmsRecipient $recipient): bool
    {
        return $this->sms->isTanzanianMobileNumber($invitee->phone)
            && $this->sms->formatPhone($invitee->phone) === $recipient->phone_snapshot
            && (int) $invitee->invitation_phone_generation === $recipient->phone_generation;
    }
}
