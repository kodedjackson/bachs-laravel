<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bachs API Credentials & Host
    |--------------------------------------------------------------------------
    */
    'public_key' => env('BACHS_PUBLIC_KEY', ''),
    'secret_key' => env('BACHS_SECRET_KEY', ''),
    'base_url' => env('BACHS_BASE_URL', 'https://api.bachs.io/v1'),

    /*
    |--------------------------------------------------------------------------
    | Default Settings
    |--------------------------------------------------------------------------
    */
    'currency' => env('BACHS_CURRENCY', 'USD'),
    'success_url' => env('BACHS_SUCCESS_URL', null),
    'cancel_url' => env('BACHS_CANCEL_URL', null),
    'webhook_secret' => env('BACHS_WEBHOOK_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Webhook Signature Tolerance
    |--------------------------------------------------------------------------
    |
    | Deliveries signed more than this many seconds ago (or in the future)
    | are rejected, to protect against replay attacks.
    |
    */
    'webhook_tolerance' => env('BACHS_WEBHOOK_TOLERANCE', 300),
];