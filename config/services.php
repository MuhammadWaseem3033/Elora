<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google_analytics' => [
        'measurement_id' => env('GOOGLE_ANALYTICS_ID'),
    ],

    'pinterest' => [
        'app_id' => env('PINTEREST_APP_ID'),
        'app_secret' => env('PINTEREST_APP_SECRET'),
        'redirect_uri' => env('PINTEREST_REDIRECT_URI'),
        'api_url' => env(
            'PINTEREST_API_URL',
            'https://api.pinterest.com/v5'
        ),
        'authorization_url' => 'https://www.pinterest.com/oauth/',
        'scopes' => [
            'user_accounts:read',
            'boards:read',
            'pins:read',
            'pins:write',
        ],
    ],

];
