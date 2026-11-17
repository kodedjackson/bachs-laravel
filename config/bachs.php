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
    | HTTP Behaviour
    |--------------------------------------------------------------------------
    |
    | timeout:     seconds allowed for each API request.
    | max_retries: extra attempts for reads (GET) after a network failure or a
    |              429/500/502/503/504 response. Writes are never retried
    |              automatically; use an idempotency key and retry yourself.
    |
    */
    'timeout' => env('BACHS_TIMEOUT', 30),
    'max_retries' => env('BACHS_MAX_RETRIES', 2),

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

    /*
    |--------------------------------------------------------------------------
    | Webhook Deduplication
    |--------------------------------------------------------------------------
    |
    | Bachs delivers at least once, so the same event can arrive more than
    | once. When enabled, an event whose "id" was already handled successfully
    | is acknowledged without dispatching events again. Processed ids are kept
    | in the cache store below for webhook_dedupe_ttl seconds.
    |
    */
    'webhook_dedupe' => env('BACHS_WEBHOOK_DEDUPE', true),
    'webhook_dedupe_ttl' => env('BACHS_WEBHOOK_DEDUPE_TTL', 86400),
    'webhook_dedupe_store' => env('BACHS_WEBHOOK_DEDUPE_STORE', null),
];