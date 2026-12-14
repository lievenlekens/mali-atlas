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
        'region' => env('SES_REGION', 'eu-north-1'),
    ],

    // Geheim stuk in de webhook-URL voor SES-meldingen: /webhooks/ses/{secret}
    'ses_webhook' => [
        'secret' => env('SES_WEBHOOK_SECRET'),
        'validate' => (bool) env('SES_WEBHOOK_VALIDATE', true),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Exact Online (België). App registreren in het Exact App Center; redirect-URL: https://atlas.malimedia.be/exact/callback
    'exact' => [
        'client_id' => env('EXACT_CLIENT_ID'),
        'client_secret' => env('EXACT_CLIENT_SECRET'),
        'base_url' => env('EXACT_BASE_URL', 'https://start.exactonline.be'),
    ],

];
