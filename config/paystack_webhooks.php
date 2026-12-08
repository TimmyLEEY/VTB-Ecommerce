<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dedicated Paystack Webhook Signing Secret
    |--------------------------------------------------------------------------
    */

    'signing_secret' => env(
        'PAYSTACK_WEBHOOK_SIGNING_SECRET'
    ),

    /*
    |--------------------------------------------------------------------------
    | Legacy Signature Compatibility
    |--------------------------------------------------------------------------
    */

    'allow_legacy_signature' => env(
        'PAYSTACK_ALLOW_LEGACY_SIGNATURE',
        true
    ),

    /*
    |--------------------------------------------------------------------------
    | Signature Timestamp Tolerance
    |--------------------------------------------------------------------------
    */

    'timestamp_tolerance' => 300,

    /*
    |--------------------------------------------------------------------------
    | Maximum Webhook Payload Size
    |--------------------------------------------------------------------------
    */

    'maximum_payload_size' => (int) env(
        'PAYSTACK_WEBHOOK_MAXIMUM_PAYLOAD_SIZE',
        262144
    ),

];