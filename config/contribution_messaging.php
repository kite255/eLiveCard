<?php

return [
    // Public registration OTP is separate from ordinary contribution reminders.
    // Dedicated shared store; never fall back to local files or memory for OTP limits.
    'public_rate_limiter_store' => env('CONTRIBUTION_PUBLIC_RATE_LIMITER_STORE', 'database'),
    'public_sms_driver' => env('CONTRIBUTION_PUBLIC_SMS_DRIVER'),
    'public_ack_enabled' => env('CONTRIBUTION_PUBLIC_ACK_ENABLED', false),
    'public_otp_enabled' => env('CONTRIBUTION_PUBLIC_OTP_ENABLED', false),
    'public_otp_allow_live' => env('CONTRIBUTION_PUBLIC_OTP_ALLOW_LIVE', false),
    'public_otp_test_phone' => env('CONTRIBUTION_PUBLIC_OTP_TEST_PHONE'),
    // Explicit opt-in; never enable on production until staging verification.
    'enabled' => env('CONTRIBUTION_SMS_ENABLED', false),
    'allow_live' => env('CONTRIBUTION_SMS_ALLOW_LIVE', false),
    'scheduled_enabled' => env('CONTRIBUTION_SMS_SCHEDULED_ENABLED', false),
    'test_phone' => env('CONTRIBUTION_SMS_TEST_PHONE'),

    // New contribution templates have independent flags from legacy WhatsApp cards.
    'whatsapp_enabled' => env('CONTRIBUTION_WA_ENABLED', false),
    'whatsapp_allow_live' => env('CONTRIBUTION_WA_ALLOW_LIVE', false),
    'whatsapp_mode' => env('CONTRIBUTION_WA_MODE', 'log'),
    'whatsapp_test_phone' => env('CONTRIBUTION_WA_TEST_PHONE'),
    'whatsapp_languages' => [
        'sw' => env('CONTRIBUTION_WA_LANGUAGE_SW', 'sw'),
        'en' => env('CONTRIBUTION_WA_LANGUAGE_EN', 'en'),
    ],
    // Configure only after matching the exact approved Meta body parameter order.
    // The approved pledge request uses an image, two body variables and a dynamic URL button.
    'whatsapp_pledge_button_base' => env('CONTRIBUTION_WA_PLEDGE_BUTTON_BASE', 'https://digital.elive.co.tz/p/'),
    'whatsapp_templates' => [
        'pledge_request' => ['sw' => env('CONTRIBUTION_WA_PLEDGE_REQUEST_SW', 'contribution_request_sw'), 'en' => env('CONTRIBUTION_WA_PLEDGE_REQUEST_EN')],
        'pledge_confirmation' => ['sw' => env('CONTRIBUTION_WA_PLEDGE_CONFIRMATION_SW'), 'en' => env('CONTRIBUTION_WA_PLEDGE_CONFIRMATION_EN')],
        'payment_acknowledgement' => ['sw' => env('CONTRIBUTION_WA_PAYMENT_ACK_SW'), 'en' => env('CONTRIBUTION_WA_PAYMENT_ACK_EN')],
        'outstanding_reminder' => ['sw' => env('CONTRIBUTION_WA_OUTSTANDING_REMINDER_SW'), 'en' => env('CONTRIBUTION_WA_OUTSTANDING_REMINDER_EN')],
        'thank_you' => ['sw' => env('CONTRIBUTION_WA_THANK_YOU_SW'), 'en' => env('CONTRIBUTION_WA_THANK_YOU_EN')],
    ],
];
