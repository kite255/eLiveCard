<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\ScheduledEventSms;
use App\Models\User;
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
    ): ScheduledEventSms {
        $this->authorize($actor, $event);
        $message = trim($message);
        $this->validateInput($event, $purpose, $audience, $message, $requestKey);

        return DB::transaction(function () use ($actor, $event, $requestKey, $purpose, $audience, $message, $scheduledAt, $inviteeIds): ScheduledEventSms {
            // Serialize creation for this event; the global UUID constraint is
            // also enforced by the database, including across events.
            $currentEvent = Event::query()->lockForUpdate()->findOrFail($event->getKey());
            $this->authorize($actor->fresh() ?? $actor, $currentEvent);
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
                'audience' => $audience,
                'message' => $message,
                'scheduled_at' => $scheduledAt->copy()->utc(),
                'status' => 'scheduled',
            ]);

            $this->snapshotRecipients($schedule, $currentEvent, $inviteeIds);

            return $schedule;
        });
    }

    private function validateInput(Event $event, string $purpose, string $audience, string $message, string $requestKey): void
    {
        $errors = [];
        if (! Str::isUuid($requestKey)) {
            $errors['request_key'] = 'Invalid confirmation reference.';
        }
        if (! in_array($purpose, ScheduledEventSms::PURPOSES, true)) {
            $errors['purpose'] = 'Choose a valid message type.';
        }
        if (! in_array($audience, ScheduledEventSms::AUDIENCES, true)) {
            $errors['audience'] = 'Choose a valid recipient audience.';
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
            'all_active' => $query->where('card_status', Invitee::CARD_STATUS_ACTIVE),
            default => throw ValidationException::withMessages(['audience' => 'Invalid recipient audience.']),
        };
    }

    private function snapshotRecipients(ScheduledEventSms $schedule, Event $event, ?array $inviteeIds): void
    {
        // A shared phone is ambiguous even when only one of its owners is
        // selected. Do not send a personalized message to that number.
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

        $query = $this->audienceQuery($event, $schedule->audience);
        if ($inviteeIds !== null) {
            $query->whereIntegerInRaw('id', $inviteeIds);
        }

        $query->chunkById(200, function ($rows) use ($schedule, $phones): void {
            foreach ($rows as $invitee) {
                if (! $this->sms->isTanzanianMobileNumber($invitee->phone)) {
                    continue;
                }
                $phone = $this->sms->formatPhone($invitee->phone);
                if (($phones[$phone] ?? 0) !== 1) {
                    continue;
                }
                $schedule->recipients()->create([
                    'invitee_id' => $invitee->id,
                    'phone_snapshot' => $phone,
                    'phone_generation' => (int) $invitee->invitation_phone_generation,
                    'status' => 'pending',
                ]);
            }
        });

        if (! $schedule->recipients()->exists()) {
            throw ValidationException::withMessages(['audience' => 'No eligible recipients with unshared Tanzanian mobile numbers.']);
        }
    }

    public function cancel(User $actor, Event $event, int $scheduleId): void
    {
        $this->authorize($actor, $event);

        DB::transaction(function () use ($event, $scheduleId): void {
            $schedule = ScheduledEventSms::query()->where('event_id', $event->id)
                ->lockForUpdate()->findOrFail($scheduleId);
            if ($schedule->status !== 'scheduled') {
                throw ValidationException::withMessages(['schedule' => 'Only pending schedules can be cancelled.']);
            }
            $schedule->update(['status' => 'cancelled', 'completed_at' => now()]);
            $schedule->recipients()->where('status', 'pending')->update(['status' => 'cancelled']);
        });
    }

    public function reschedule(User $actor, Event $event, int $scheduleId, CarbonInterface $scheduledAt, string $message): void
    {
        $this->authorize($actor, $event);
        $message = trim($message);
        if ($message === '' || mb_strlen($message) > 5000) {
            throw ValidationException::withMessages(['message' => 'Enter a message of between 1 and 5000 characters.']);
        }

        DB::transaction(function () use ($event, $scheduleId, $scheduledAt, $message): void {
            $schedule = ScheduledEventSms::query()->where('event_id', $event->id)
                ->lockForUpdate()->findOrFail($scheduleId);
            if ($schedule->status !== 'scheduled') {
                throw ValidationException::withMessages(['schedule' => 'Only pending schedules can be edited.']);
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
