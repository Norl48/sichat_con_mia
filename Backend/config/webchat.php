<?php

return [
    'enabled' => env('WEBCHAT_ENABLED', true),

    'allowed_origins' => array_filter(array_map('trim',
        explode(',', env('WEBCHAT_ALLOWED_ORIGINS', '*'))
    )),

    'rate_limit_per_minute' => (int) env('WEBCHAT_RATE_LIMIT', 60),

    'default_name' => env('WEBCHAT_DEFAULT_NAME', 'Visitante web'),

    'pusher' => [
        'key' => env('PUSHER_APP_KEY'),
        'cluster' => env('PUSHER_APP_CLUSTER', 'us2'),
    ],
];
