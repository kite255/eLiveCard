<?php

namespace App\Services;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use App\Support\WhatsAppPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RestrictedEventOperations
{
    public function updateEvent(User $actor, int $eventId, array $input): Event
    {
        return DB::transaction(function () use ($actor, $eventId, $input): Event {
            $event = $this->authorizedEvent($actor, $eventId, 'events.edit');
            $data = Validator::make($input, [
                'title' => ['required', 'string', 'max:255'],
                'venue_name' => ['nullable', 'string', 'max:255'],
                'venue_address' => ['nullable', 'string', 'max:2000'],
            ])->validate();
            $event->update($data);
            $this->audit($actor, $event, $eventId, 'event.updated', 'Event details updated by restricted staff.', array_keys($data));

            return $event;
        });
    }

    public function createInvitee(User $actor, int $eventId, array $input): Invitee
    {
        return DB::transaction(function () use ($actor, $eventId, $input): Invitee {
            $this->authorizedEvent($actor, $eventId, 'invitees.create');
            $data = $this->inviteeData($eventId, $input, null);
            $card = CardType::query()->where('event_id', $eventId)->where('is_active', true)->whereKey($data['card_type_id'])->lockForUpdate()->first();
            if (! $card) {
                throw ValidationException::withMessages(['card_type_id' => 'Choose an active card type for this event.']);
            }
            // Use the existing model lifecycle for serial, RSVP and QR tokens.
            $invitee = Invitee::create($data + ['event_id' => $eventId, 'allowed_guests' => max(1, (int) $card->allowed_people)]);
            $this->audit($actor, $invitee, $eventId, 'invitee.created', 'Invitee added by restricted staff.', array_keys($data));

            return $invitee;
        });
    }

    public function updateInvitee(User $actor, int $eventId, int $inviteeId, array $input): Invitee
    {
        return DB::transaction(function () use ($actor, $eventId, $inviteeId, $input): Invitee {
            $this->authorizedEvent($actor, $eventId, 'invitees.edit');
            $invitee = Invitee::query()->where('event_id', $eventId)->whereKey($inviteeId)->lockForUpdate()->firstOrFail();
            // No card-type, guest-limit, tokens, RSVP, check-in, messaging or event ownership mutation.
            $data = $this->inviteeData($eventId, $input, $invitee);
            $invitee->update($data);
            $this->audit($actor, $invitee, $eventId, 'invitee.updated', 'Invitee contact details updated by restricted staff.', array_keys($data));

            return $invitee;
        });
    }

    private function authorizedEvent(User $actor, int $eventId, string $permission): Event
    {
        // Serialize with grant/revoke and deactivation, which lock the acting user's row.
        $current = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
        abort_unless(config('restricted_staff.enabled') && app(ScopedFeaturePermissionService::class)->allows($current, 'event', $eventId, $permission), 403);

        return Event::query()->whereKey($eventId)->lockForUpdate()->firstOrFail();
    }

    private function inviteeData(int $eventId, array $input, ?Invitee $invitee): array
    {
        $unique = Rule::unique('invitees', 'name')->where('event_id', $eventId);
        if ($invitee) {
            $unique->ignore($invitee->id);
        }
        $rules = [
            'name' => ['required', 'string', 'max:255', $unique],
            'phone' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, \Closure $fail): void {
                if (WhatsAppPhone::normalize((string) $value) === null) {
                    $fail('Enter a valid Tanzanian mobile number or an international WhatsApp number with its country code.');
                }
            }],
            'email' => ['nullable', 'email', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
        ];
        if (! $invitee) {
            $rules['card_type_id'] = ['required', 'integer', 'min:1', Rule::exists('card_types', 'id')->where('event_id', $eventId)->where('is_active', true)];
        }
        $data = Validator::make($input, $rules)->validate();
        $data['phone'] = WhatsAppPhone::normalize($data['phone']);

        return $data;
    }

    private function audit(User $actor, \Illuminate\Database\Eloquent\Model $subject, int $eventId, string $action, string $description, array $fields): void
    {
        // Names, phone numbers, credentials and private tokens are not duplicated into this audit payload.
        $entry = AuditLogService::record(action: $action, subject: $subject, eventId: $eventId,
            description: $description, metadata: ['source' => 'restricted_staff', 'fields' => $fields], userId: $actor->id);
        abort_unless($entry !== null, 500, 'Unable to record the audit entry.');
    }
}
