<?php

namespace App\Support;

use App\Models\CardType;
use App\Models\Event;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class InviteeFormAuthorization
{
    public static function validate(?User $user, array $data, ?int $existingEventId = null): void
    {
        $eventId = (int) ($data['event_id'] ?? 0);
        $event = Event::query()->find($eventId);
        abort_unless($user && $user->canManageInvitees() && $event && $user->canManageEvent($event), 403);

        // Moving a cardholder between events can expose existing cards, tokens and delivery history.
        if ($existingEventId !== null && $existingEventId !== $eventId) {
            throw ValidationException::withMessages(['data.event_id' => 'Existing invitees cannot be moved between events.']);
        }

        if (! CardType::query()->where('event_id', $eventId)->whereKey((int) ($data['card_type_id'] ?? 0))->exists()) {
            throw ValidationException::withMessages(['data.card_type_id' => 'Choose a card type belonging to this event.']);
        }
    }
}
