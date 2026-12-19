<?php

return [
    // Administrator access always requires a second factor. Tests may override
    // this explicitly when exercising unrelated screens with fixture sessions.
    'admin_mfa_required' => true,
    'admin_challenge_seconds' => 300,
    'mobile_token_days' => 30,
];
