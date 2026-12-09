<?php

return [
    'categories' => [
        'event_setup' => 'Event Setup',
        'invitees_cards' => 'Invitees & Cards',
        'distribution' => 'Invitation Distribution',
        'rsvp_attendance' => 'RSVP & Attendance',
        'event_day' => 'Event Day Preparation',
        'post_event' => 'Post-Event Activities',
    ],

    'items' => [
        // Key, category, title, verification, required.

        ['event_information', 'event_setup', 'Event information completed', 'automatic', true],
        ['venue_confirmed', 'event_setup', 'Venue confirmed', 'manual', true],
        ['event_program', 'event_setup', 'Event program reviewed', 'manual', false],
        ['card_types', 'event_setup', 'Card types configured', 'automatic', true],
        ['card_templates', 'event_setup', 'Card templates configured', 'automatic', true],
        ['design_approved', 'event_setup', 'Invitation design approved', 'manual', true],

        ['invitees_registered', 'invitees_cards', 'Invitees registered', 'automatic', true],
        ['duplicates_reviewed', 'invitees_cards', 'Duplicate invitees reviewed', 'manual', true],
        ['invitee_list_approved', 'invitees_cards', 'Final invitee list approved', 'manual', true],
        ['cards_generated', 'invitees_cards', 'Invitation cards generated', 'automatic', true],
        ['private_page_reviewed', 'invitees_cards', 'Private invitation page verified', 'manual', true],

        ['whatsapp_invitations', 'distribution', 'WhatsApp invitations submitted', 'automatic', false],
        ['sms_invitations', 'distribution', 'SMS invitations submitted', 'automatic', false],
        ['distribution_complete', 'distribution', 'Invitation distribution completed', 'automatic', true],
        ['failed_messages', 'distribution', 'Failed invitations reviewed', 'manual', true],

        ['rsvp_responses', 'rsvp_attendance', 'RSVP responses monitored', 'automatic', false],
        ['attendance_approved', 'rsvp_attendance', 'Final attendance reviewed', 'manual', false],
        ['table_allocation', 'rsvp_attendance', 'Table allocation completed', 'automatic', false],
        ['reminders_sent', 'rsvp_attendance', 'Reminder messages reviewed', 'manual', false],

        ['gate_accounts', 'event_day', 'Gate scanner accounts configured', 'automatic', true],
        ['qr_test', 'event_day', 'QR scanning tested', 'manual', true],
        ['guest_limits', 'event_day', 'Guest limits verified', 'manual', true],
        ['gate_briefing', 'event_day', 'Gate team briefing completed', 'manual', true],

        ['attendance_report', 'post_event', 'Attendance report reviewed', 'manual', true],
        ['thank_you', 'post_event', 'Thank-you messages submitted', 'automatic', false],
        ['post_event_failures', 'post_event', 'Failed messages reviewed', 'manual', false],
        ['final_report', 'post_event', 'Final event report approved', 'manual', true],
        ['event_closed', 'post_event', 'Event closed', 'automatic', true],
    ],
];
