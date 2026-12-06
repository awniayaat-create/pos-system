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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // ZainCash merchant gateway (modules/Wallets). Empty = wallets are paid by QR and a typed transfer number.
    // ZainCash API v2 (client id + secret + API key from ZainCash); the older msisdn API below still works.
    'zaincash' => [
        'client_id' => env('ZAINCASH_CLIENT_ID'),
        'client_secret' => env('ZAINCASH_CLIENT_SECRET'),
        'api_key' => env('ZAINCASH_API_KEY'),
        'base_url' => env('ZAINCASH_BASE_URL'),
        'msisdn' => env('ZAINCASH_MSISDN'),
        'merchant_id' => env('ZAINCASH_MERCHANT_ID'),
        'secret' => env('ZAINCASH_SECRET'),
        'service_type' => env('ZAINCASH_SERVICE_TYPE', 'POS'),
        'live' => (bool) env('ZAINCASH_LIVE', false),
    ],

    // Qi Card payment gateway: terminal user, password and id from Qi; base URL empty = Qi's sandbox.
    'qicard' => [
        'username' => env('QICARD_USERNAME'),
        'password' => env('QICARD_PASSWORD'),
        'terminal_id' => env('QICARD_TERMINAL_ID'),
        'base_url' => env('QICARD_BASE_URL'),
        'notification_url' => env('QICARD_NOTIFICATION_URL'),
    ],

];
