<?php

return [
    'replay_enabled' => env('DISCOVERY_REPLAY_ENABLED', false),
    // A normal administrator session alone cannot reset a viewer's passes.
    'replay_admin_ids' => array_filter(array_map('trim', explode(',', (string) env('DISCOVERY_REPLAY_ADMIN_IDS', '')))),
];
