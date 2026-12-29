<?php

return [
    // Explicit opt-in; never enable on production until staging verification.
    'enabled' => env('CONTRIBUTION_SMS_ENABLED', false),
    'allow_live' => env('CONTRIBUTION_SMS_ALLOW_LIVE', false),
    'scheduled_enabled' => env('CONTRIBUTION_SMS_SCHEDULED_ENABLED', false),
    'test_phone' => env('CONTRIBUTION_SMS_TEST_PHONE'),
];
