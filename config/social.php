<?php

return [

    'pinterest' => [

        'publishing_enabled' => env(
            'PINTEREST_PUBLISHING_ENABLED',
            false
        ),

        'automatic_scheduling' => env(
            'PINTEREST_AUTOMATIC_SCHEDULING',
            false
        ),

        'activation_at' => env('PINTEREST_ACTIVATION_AT'),

        'daily_limit' => 12,

        'interval_minutes' => 120,

        'timezone' => 'Asia/Karachi',

        'queue' => 'social-publishing',

        'dispatch_limit' => 12,

        'max_attempts' => 3,

        'retry_delay_minutes' => 15,

        'processing_timeout_minutes' => 10,

    ],

];
