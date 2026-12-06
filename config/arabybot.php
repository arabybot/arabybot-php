<?php

/*
 * ArabyBot — published with: php artisan vendor:publish --tag=arabybot-config
 *
 * Keys come from the ArabyBot dashboard:
 *   send key  abk_…       Developer tools
 *   OTP keys  ab_otp_… + sk_otp_…   OTP → your app
 *   store key abst_…      Store settings → Connect other software → API keys
 */

return [

    'send_key' => env('ARABYBOT_SEND_KEY'),

    'otp_public_key' => env('ARABYBOT_OTP_PUBLIC_KEY'),

    'otp_secret' => env('ARABYBOT_OTP_SECRET'),

    'store_key' => env('ARABYBOT_STORE_KEY'),

    // The secret of a store webhook you added in the store settings (used by your own controller).
    'webhook_secret' => env('ARABYBOT_WEBHOOK_SECRET'),

    // Milliseconds to wait for an answer.
    'timeout' => (int) env('ARABYBOT_TIMEOUT', 30000),

    // Tries after a 429 (when the wait is short) and, for reads and sends with a reference, after a lost answer.
    'max_retries' => (int) env('ARABYBOT_MAX_RETRIES', 2),

    // The longest wait in seconds the client accepts before trying again after a 429.
    'max_retry_wait' => (int) env('ARABYBOT_MAX_RETRY_WAIT', 60),

    // Notifications sent with the "arabybot" channel go from this number when the message names none.
    'from' => env('ARABYBOT_FROM'),

];
