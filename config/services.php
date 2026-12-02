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

    'google' => [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'redirect' => env('GOOGLE_REDIRECT_URI'),
],

'paystack' => [

    /*
    |--------------------------------------------------------------------------
    | API credentials
    |--------------------------------------------------------------------------
    */

    'public_key' => env('PAYSTACK_PUBLIC_KEY'),

    'secret_key' => env('PAYSTACK_SECRET_KEY'),

    'base_url' => env(
        'PAYSTACK_PAYMENT_URL',
        'https://api.paystack.co'
    ),

    /*
    |--------------------------------------------------------------------------
    | Merchant configuration
    |--------------------------------------------------------------------------
    */

    'environment' => env(
        'PAYSTACK_ENVIRONMENT',
        'test'
    ),

    'currency' => env(
        'PAYSTACK_CURRENCY',
        'NGN'
    ),

    'merchant_account' => env(
        'PAYSTACK_MERCHANT_ACCOUNT',
        'vtb-development'
    ),

    /*
    |--------------------------------------------------------------------------
    | Enabled payment channels
    |--------------------------------------------------------------------------
    */

    'channels' => [

        'card' => env(
            'PAYSTACK_CARD_ENABLED',
            true
        ),

        'bank_transfer' => env(
            'PAYSTACK_BANK_TRANSFER_ENABLED',
            true
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP configuration
    |--------------------------------------------------------------------------
    */

    'http' => [

        'timeout' => (int) env(
            'PAYSTACK_HTTP_TIMEOUT',
            30
        ),

        'connect_timeout' => (int) env(
            'PAYSTACK_CONNECT_TIMEOUT',
            10
        ),

    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook authentication
    |--------------------------------------------------------------------------
    */

    'webhook' => [

        'signing_secret' => env(
            'PAYSTACK_WEBHOOK_SIGNING_SECRET'
        ),

        'signing_key_id' => env(
            'PAYSTACK_WEBHOOK_SIGNING_KEY_ID'
        ),

        'signature_tolerance_seconds' => 300,

    ],

    /*
    |--------------------------------------------------------------------------
    | Customer payment status polling
    |--------------------------------------------------------------------------
    */

    'poll_interval' => (int) env(
        'PAYSTACK_STATUS_POLL_INTERVAL',
        3000
    ),

],

];
