<?php

return [
    // Keep new dispatch disabled until staging acceptance and duplicate
    // protection across existing automatic reminder paths are verified.
    'enabled' => (bool) env('SCHEDULED_EVENT_SMS_ENABLED', false),
];
