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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'payments' => [
        'mock_purchases' => (bool) env('PAYMENTS_MOCK_PURCHASES', false),
        'platform_fee_percent' => (float) env('PLATFORM_FEE_PERCENT', 8.0),
        'order_customer_service_fee_percent' => (float) env('ORDER_CUSTOMER_SERVICE_FEE_PERCENT', 0.0),
        'withdrawal_fee_percent' => (float) env('WITHDRAWAL_FEE_PERCENT', 0.0),
        'payout_min_threshold' => (float) env('PAYOUT_MIN_THRESHOLD', 2300.0),
    ],

    'payment_gateway' => [
        'driver' => env('PAYMENT_GATEWAY_DRIVER', 'stub'),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
        'is_sandbox' => (bool) env('PAYMENT_GATEWAY_IS_SANDBOX', false),
    ],

    'legal' => [
        'blocked_registry_pepper' => env('BLOCKED_REGISTRY_PEPPER', ''),
    ],
];
