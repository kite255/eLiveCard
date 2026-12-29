<?php

return [
    // Explicit opt-in; never enable on production until staging verification.
    'enabled' => env('CONTRIBUTION_SMS_ENABLED', false),
    'allow_live' => env('CONTRIBUTION_SMS_ALLOW_LIVE', false),
    'test_phone' => env('CONTRIBUTION_SMS_TEST_PHONE'),
];
