<?php

namespace App\Support;

use App\Models\Invitee;

final class PrivateInvitationAccess
{
    public static function allows(Invitee $invitee): bool
    {
        if (! $invitee->event || $invitee->event->status === 'cancelled') {
            return false;
        }

        // Preserve legacy invitations and access to memories after check-in.
        return blank($invitee->card_status) || in_array($invitee->card_status, [
            Invitee::CARD_STATUS_ACTIVE,
            Invitee::CARD_STATUS_USED,
            'sent',
            'generated',
        ], true);
    }
}
