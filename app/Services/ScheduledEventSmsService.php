<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\ScheduledEventSms;
use App\Models\User;
use App\Support\EliveMessagePlaceholders;
use App\Support\SmsSegmentEstimate;
use Illuminate\Support\LazyCollection;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ScheduledEventSmsService
{
    public function __construct(private SmsService $sms)
    {
    }

    public function authorize(User $actor, Event $event): void
    {
        abort_unless($actor->canSendMessages() && $actor->canManageEvent($event), 403);
    }

    /**
     * Snapshot the explicitly confirmed audience. Null IDs mean the full event;
     * an empty array means no recipients, never the full event.
     */
    public function create(
        User $actor,
        Event $event,
        string $requestKey,
        string $purpose,
        string $audience,
        string $message,
        CarbonInterface $scheduledAt,
        ?array $inviteeIds = null,
        ?string $resendReason = null,
        bool $resendConfirmed = false,
    ): ScheduledEventSms {
        $this->authorize($actor, $event);
        $message = trim(\App\Support\SmsSwahiliSpelling::normalize($message));
        $this->validateInput($event, $purpose, $audience, $message, $requestKey);
        if ($resendReason !== null && (! config('scheduled_sms.enabled', false) || ! $resendConfirmed
            || mb_strlen(trim($resendReason)) > 500
            || ! in_array($purpose, [...ScheduledSmsDeliveryEvidence::REMINDER_TYPES, 'thank_you'], true))) {
            throw ValidationException::withMessages(['resend_reason' => 'Confirm the resend, select a standard message type and use a reason of at most 500 characters.']);
        }

        return DB::transaction(function () use ($actor, $event, $requestKey, $purpose, $audience, $message, $scheduledAt, $inviteeIds, $resendReason, $resendConfirmed): ScheduledEventSms {
            // Serialize creation for this event; the global UUID constraint is
            // also enforced by the database, including across events.
            $currentEvent = Event::query()->lockForUpdate()->findOrFail($event->getKey());
            $currentActor = $actor->fresh();
            abort_unless($currentActor, 403);
            $this->authorize($currentActor, $currentEvent);
            $this->validateInput($currentEvent, $purpose, $audience, $message, $requestKey);

            $existing = ScheduledEventSms::query()->where('request_key', $requestKey)->first();
            if ($existing) {
                abort_unless((int) $existing->event_id === (int) $currentEvent->id
                    && (int) $existing->created_by === (int) $actor->id, 403);

                // Replayed confirmations return the original campaign, never
                // modify its payload or create a second campaign.
                return $existing;
            }

            $schedule = ScheduledEventSms::query()->create([
                'event_id' => $currentEvent->id,
                'created_by' => $actor->id,
                'request_key' => $requestKey,
                'purpose' => $purpose,
                'send_mode' => $resendReason !== null ? ScheduledEventSms::MODE_RESEND : ScheduledEventSms::MODE_NORMAL,
                'audience' => $audience,
                'message' => $message,
                'scheduled_at' => $scheduledAt->copy()->utc(),
                'status' => 'scheduled',
            ]);

            $this->snapshotRecipients($schedule, $currentEvent, $inviteeIds, $resendReason !== null);
            if ($resendReason !== null) {
                foreach ($schedule->recipients()->lazyById(200) as $recipient) {
                    app(ScheduledSmsResendAuthorization::class)->reserve($currentActor, $recipient, $resendReason, $resendConfirmed);
                }
            }

            return $schedule;
        });
    }

    private function validateInput(Event $event, string $purpose, string $audience, string $message, string $requestKey): void
    {
        $errors = [];
        if (! $event->fresh()?->allowsSms($purpose)) {
            $errors['event'] = 'SMS is disabled for this event or message type.';
        }
        if (! Str::isUuid($requestKey)) {
            $errors['request_key'] = 'Invalid confirmation reference.';
        }
        if (! in_array($purpose, ScheduledEventSms::PURPOSES, true)) {
            $errors['purpose'] = 'Choose a valid message type.';
        }
        if (! in_array($audience, ScheduledEventSms::AUDIENCES, true)) {
            $errors['audience'] = 'Choose a valid recipient audience.';
        }
        if (! $this->audienceMatchesPurpose($purpose, $audience)) {
            $errors['audience'] = 'Choose an audience appropriate to this message type.';
        }
        if ($message === '' || mb_strlen($message) > 5000) {
            $errors['message'] = 'Enter a message of between 1 and 5000 characters.';
        }
        if (in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_CANCELLED], true)) {
            $errors['event'] = 'Messages cannot be scheduled for draft or cancelled events.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function audienceQuery(Event $event, string $audience): Builder
    {
        $query = Invitee::query()
            ->where('event_id', $event->id)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereIn('card_status', [Invitee::CARD_STATUS_ACTIVE, Invitee::CARD_STATUS_USED]);

        return match ($audience) {
            'pending_rsvp' => $query->where('card_status', Invitee::CARD_STATUS_ACTIVE)
                ->where(fn (Builder $q) => $q->whereNull('rsvp_status')->orWhereIn('rsvp_status', ['', Invitee::RSVP_PENDING, Invitee::RSVP_MAYBE])),
            'attending' => $query->where('rsvp_status', Invitee::RSVP_ATTENDING),
            'checked_in' => $query->where(fn (Builder $q) => $q->whereNotNull('checked_in_at')->orWhere('checked_in_count', '>', 0)),
            'all_active' => $query,
            default => throw ValidationException::withMessages(['audience' => 'Invalid recipient audience.']),
        };
    }

    private function audienceMatchesPurpose(string $purpose, string $audience): bool
    {
        return match ($purpose) {
            'rsvp_pending_reminder' => $audience === 'pending_rsvp',
            'attending_reminder', 'event_day_reminder' => $audience === 'attending',
            default => in_array($audience, ScheduledEventSms::AUDIENCES, true),
        };
    }

    private function eligibleRecipients(Event $event, string $purpose, string $audience, ?array $inviteeIds, bool $resend = false): LazyCollection
    {
        $phones = [];
        Invitee::query()->where('event_id', $event->id)->whereNotNull('phone')
            ->select(['id', 'phone'])->chunkById(500, function ($rows) use (&$phones): void {
                foreach ($rows as $row) {
                    if ($this->sms->isTanzanianMobileNumber($row->phone)) {
                        $phone = $this->sms->formatPhone($row->phone);
                        $phones[$phone] = ($phones[$phone] ?? 0) + 1;
                    }
                }
            });

        $query = $this->audienceQuery($event, $audience)
            ->with(['event', 'cardType']);
        if ($inviteeIds !== null) {
            $query->whereIntegerInRaw('id', $inviteeIds);
        }

        if ($resend) {
            return $query->lazyById(200)->filter(function (Invitee $invitee) use ($phones, $purpose): bool {
                if (! $this->sms->isTanzanianMobileNumber($invitee->phone)
                    || ($phones[$this->sms->formatPhone($invitee->phone)] ?? 0) !== 1) {
                    return false;
                }
                $prior = app(ScheduledSmsResendPolicy::class)->candidate($invitee, $purpose);
                return $prior && ! DB::table('scheduled_sms_resend_authorizations')
                    ->where('prior_sms_log_id', $prior->id)->where('status', '!=', 'cancelled')->exists();
            });
        }

        // Exclude known standard-message attempts. Worker claims remain
        // authoritative if another sender processes a recipient concurrently.
        if (in_array($purpose, ScheduledSmsDeliveryEvidence::REMINDER_TYPES, true)) {
            $query->whereNotExists(function ($claim) use ($purpose): void {
                $claim->selectRaw('1')->from('event_reminder_sms_claims')
                    ->whereColumn('event_reminder_sms_claims.event_id', 'invitees.event_id')
                    ->whereColumn('event_reminder_sms_claims.invitee_id', 'invitees.id')
                    ->where('purpose', $purpose);
            });
        } elseif ($purpose === 'thank_you') {
            $query->whereNotExists(function ($claim): void {
                $claim->selectRaw('1')->from('automatic_thank_you_sends')
                    ->whereColumn('automatic_thank_you_sends.event_id', 'invitees.event_id')
                    ->whereColumn('automatic_thank_you_sends.invitee_id', 'invitees.id')
                    ->where('channel', 'sms');
            });
        }
        if ($purpose !== 'custom_reminder') {
            $types = $purpose === 'thank_you' ? ['thank_you', 'thank_you_sms'] : [$purpose];
            $query->whereDoesntHave('smsLogs', function ($logs) use ($types): void {
                $logs->whereColumn('sms_logs.event_id', 'invitees.event_id')
                    ->whereIn('sms_type', $types);
            });
        }

        return $query->lazyById(200)->filter(function (Invitee $invitee) use ($phones): bool {
            return $this->sms->isTanzanianMobileNumber($invitee->phone)
                && ($phones[$this->sms->formatPhone($invitee->phone)] ?? 0) === 1;
        });
    }

    public function preview(User $actor, Event $event, string $purpose, string $audience, string $message, ?array $inviteeIds = null, bool $resend = false): array
    {
        $this->authorize($actor, $event);
        if (! in_array($purpose, ScheduledEventSms::PURPOSES, true) || ! $this->audienceMatchesPurpose($purpose, $audience)) {
            return ['recipients' => 0, 'segments' => 0];
        }

        $count = 0;
        $segments = 0;
        foreach ($this->eligibleRecipients($event, $purpose, $audience, $inviteeIds, $resend) as $invitee) {
            $count++;
            $segments += SmsSegmentEstimate::count(trim(EliveMessagePlaceholders::render(\App\Support\SmsSwahiliSpelling::normalize($message), $invitee, readOnly: true)));
        }

        return ['recipients' => $count, 'segments' => $segments];
    }

    private function snapshotRecipients(ScheduledEventSms $schedule, Event $event, ?array $inviteeIds, bool $resend = false): void
    {
        foreach ($this->eligibleRecipients($event, $schedule->purpose, $schedule->audience, $inviteeIds, $resend) as $invitee) {
            $schedule->recipients()->create([
                'invitee_id' => $invitee->id,
                'phone_snapshot' => $this->sms->formatPhone($invitee->phone),
                'phone_generation' => (int) $invitee->invitation_phone_generation,
                'status' => 'pending',
            ]);
        }

        if (! $schedule->recipients()->exists()) {
            throw ValidationException::withMessages(['audience' => 'No eligible recipients with unshared Tanzanian mobile numbers and no conflicting delivery attempts.']);
        }
    }

    public function cancel(User $actor, Event $event, int $scheduleId): void
    {
        $this->authorize($actor, $event);

        DB::transaction(function () use ($actor, $event, $scheduleId): void {
            $schedule = ScheduledEventSms::query()->where('event_id', $event->id)
                ->lockForUpdate()->findOrFail($scheduleId);
            if ($schedule->status !== 'scheduled') {
                throw ValidationException::withMessages(['schedule' => 'Only pending schedules can be cancelled.']);
            }
            $recipientIds = $schedule->recipients()->where('status', 'pending')->select('id');
            $reservations = DB::table('scheduled_sms_resend_authorizations')
                ->whereIn('recipient_id', $recipientIds)->where('status', 'authorized')
                ->whereNull('consumed_at');
            $released = $reservations->update(['status' => 'cancelled', 'updated_at' => now()]);
            if ($released > 0 && ! AuditLogService::record('sms.resend_cancelled', $schedule, $event->id,
                'Unconsumed resend authorizations cancelled before submission.',
                metadata: ['schedule_id' => $schedule->id, 'released_count' => $released], userId: $actor->id)) {
                throw ValidationException::withMessages(['schedule' => 'Cancellation could not be audited.']);
            }

            $schedule->update(['status' => 'cancelled', 'completed_at' => now()]);
            $schedule->recipients()->where('status', 'pending')->update(['status' => 'cancelled']);
        });
    }

    public function reschedule(User $actor, Event $event, int $scheduleId, CarbonInterface $scheduledAt, string $message): void
    {
        $this->authorize($actor, $event);
        $message = trim(\App\Support\SmsSwahiliSpelling::normalize($message));
        if ($message === '' || mb_strlen($message) > 5000) {
            throw ValidationException::withMessages(['message' => 'Enter a message of between 1 and 5000 characters.']);
        }

        DB::transaction(function () use ($event, $scheduleId, $scheduledAt, $message): void {
            $schedule = ScheduledEventSms::query()->where('event_id', $event->id)
                ->lockForUpdate()->findOrFail($scheduleId);
            if ($schedule->status !== 'scheduled') {
                throw ValidationException::withMessages(['schedule' => 'Only pending schedules can be edited.']);
            }
            if ($schedule->send_mode === ScheduledEventSms::MODE_RESEND && $schedule->message !== $message) {
                throw ValidationException::withMessages(['message' => 'Resend content was authorized when scheduled. Cancel and create a new resend to change the message.']);
            }
            $schedule->update(['scheduled_at' => $scheduledAt->copy()->utc(), 'message' => $message]);
        });
    }

    public function makeDueNow(User $actor, Event $event, int $scheduleId): void
    {
        $this->authorize($actor, $event);

        DB::transaction(function () use ($event, $scheduleId): void {
            $schedule = ScheduledEventSms::query()->where('event_id', $event->id)
                ->lockForUpdate()->findOrFail($scheduleId);
            if ($schedule->status !== 'scheduled') {
                throw ValidationException::withMessages(['schedule' => 'Only pending schedules can be sent now.']);
            }
            $schedule->update(['scheduled_at' => now()->utc()]);
        });
    }
}
