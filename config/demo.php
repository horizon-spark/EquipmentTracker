<?php

return [
    'reset' => [
        'enabled' => (bool) env('DEMO_RESET_ENABLED', false),
        'cron' => (string) env('DEMO_RESET_CRON', '0 4 * * *'),
    ],

    'user' => [
        'email' => env('DEMO_USER_EMAIL'),
        'name' => (string) env('DEMO_USER_NAME', 'Демо'),
        'password' => env('DEMO_USER_PASSWORD'),
    ],
];
