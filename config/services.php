<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    // SMS. Nothing is sent until it is enabled with a token and an approved sender.
    'taqnyat' => [
        'enabled' => (bool) env('TAQNYAT_ENABLED', false),
        'base_url' => env('TAQNYAT_BASE_URL', 'https://api.taqnyat.sa'),
        'token' => env('TAQNYAT_API_TOKEN'),
        'sender' => env('TAQNYAT_SENDER_NAME'),
        // Seconds. Keep it below the 20 second timeout of the apps.
        'timeout' => (int) env('TAQNYAT_TIMEOUT', 10),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
