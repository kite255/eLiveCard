<?php

return [
    // Only enable in staging after the authorization tests pass.
    'enabled' => env('RESTRICTED_STAFF_WORKSPACE_ENABLED', false),
];
