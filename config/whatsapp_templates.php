<?php

return [
    // Provider identities are independent of the language of the message text.
    // Existing event and campaign selections are not overwritten.
    'invitation' => [
        'name' => env('WHATSAPP_INVITATION_QUICK_REPLY_LOCATION', false)
            ? 'social_invitation_sw_v2' : 'social_invitation_sw_v1',
        'language' => 'sw',
        'header' => 'IMAGE',
        'body_fields' => ['invitee.name', 'event.title', 'card_type.name', 'event.venue', 'event.time'],
        'buttons' => env('WHATSAPP_INVITATION_QUICK_REPLY_LOCATION', false)
            ? ['QUICK_REPLY', 'QUICK_REPLY', 'QUICK_REPLY']
            : ['QUICK_REPLY', 'QUICK_REPLY', 'URL'],
        'url' => env('WHATSAPP_INVITATION_QUICK_REPLY_LOCATION', false)
            ? null : 'https://digital.elive.co.tz/l/{{1}}',
    ],
    'contribution' => [
        'name' => 'contribution_card',
        'language' => 'en',
        'header' => 'IMAGE',
        // Existing contribution sender supplies only the recipient name.
        'body_fields' => ['recipient.name'],
        'buttons' => [],
    ],
    'registration_confirmation' => [
        'name' => 'event_registration_confirmation',
        'language' => 'sw',
        'header' => 'IMAGE',
        'body_fields' => ['participant.name', 'event.title', 'participant.category', 'event.venue'],
        'buttons' => [],
    ],
];
