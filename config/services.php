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

    // Tap Payments. A key starting sk_test_ is test mode: no real money moves. Set TAP_SECRET_KEY in the host's environment, never in code.
    'tap' => [
        'key' => env('TAP_SECRET_KEY'),
        'url' => 'https://api.tap.company/v2',
        'currency' => 'SAR',
    ],

    // Who the plan receipts come from: the company that sells the ERP. Set in the host's environment.
    'billing_issuer' => [
        'name' => env('BILLING_ISSUER_NAME'), 'vat' => env('BILLING_ISSUER_VAT'), 'cr' => env('BILLING_ISSUER_CR'), 'address' => env('BILLING_ISSUER_ADDRESS'),
    ],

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

];
