<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default payment provider
    |--------------------------------------------------------------------------
    */

    'default_provider' => 'paystack',

    'currency' => 'NGN',

    /*
    |--------------------------------------------------------------------------
    | Payment references
    |--------------------------------------------------------------------------
    */

    'reference_prefix' => 'VTB-PAY',

    'refund_reference_prefix' => 'VTB-REF',

    /*
    |--------------------------------------------------------------------------
    | Payment attempts
    |--------------------------------------------------------------------------
    */

    'attempts' => [

        'maximum_per_order' => 5,

        'maximum_unresolved_per_order' => 1,

        'allow_retry_after_failure' => true,

        'allow_retry_after_expiry' => true,

        'allow_retry_when_uncertain' => false,

    ],

    /*
    |--------------------------------------------------------------------------
    | Payment verification
    |--------------------------------------------------------------------------
    */

  'verification' => [

    'require_exact_amount' => true,

    'require_exact_currency' => true,

    'require_matching_reference' => true,

    'require_matching_environment' => true,

    'require_matching_merchant' => true,

    'require_unique_provider_transaction' => true,

    'verify_webhook_transactions' => true,

    'verify_callback_transactions' => true,

    'future_clock_skew_seconds' => 120,

    'initialization_clock_skew_seconds' => 60,

],

    /*
    |--------------------------------------------------------------------------
    | Payment reconciliation
    |--------------------------------------------------------------------------
    */

    'reconciliation' => [

        'enabled' => true,

        'batch_size' => 100,

        'maximum_automatic_attempts' => 20,

        'retry_delays_seconds' => [
            30,
            60,
            120,
            300,
            900,
            1800,
            3600,
            10800,
        ],

        'review_after_exhaustion' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook processing
    |--------------------------------------------------------------------------
    */

    'webhooks' => [

        'maximum_payload_bytes' => 262144,

        'processing_lease_seconds' => 120,

        'maximum_processing_attempts' => 9,

        'retry_delays_seconds' => [
            30,
            60,
            120,
            300,
            900,
            1800,
            3600,
            10800,
        ],

        'payload_retention_days' => 30,

        'persist_before_acknowledgement' => true,

        'review_after_exhaustion' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | Payment discrepancies
    |--------------------------------------------------------------------------
    */

    'discrepancies' => [

        'review_underpayments' => true,

        'review_overpayments' => true,

        'review_duplicate_payments' => true,

        'review_late_payments' => true,

        'review_currency_mismatches' => true,

        'automatically_apply_late_payments' => false,

        'automatically_refund_discrepancies' => false,

    ],

    /*
    |--------------------------------------------------------------------------
    | Refund configuration
    |--------------------------------------------------------------------------
    */

    'refunds' => [

        'enabled' => true,

        'allow_full_refunds' => true,

        'allow_partial_refunds' => true,

        'require_admin_approval' => true,

        'require_provider_verification' => true,

        'reserve_pending_refund_amounts' => true,

        'automatically_retry_uncertain_submissions' => false,

        'automatically_restock_items' => false,

    ],

    /*
    |--------------------------------------------------------------------------
    | Customer status polling
    |--------------------------------------------------------------------------
    */

    'polling' => [

        'minimum_interval_ms' => 3000,

        'maximum_interval_ms' => 15000,

        'backoff_enabled' => true,

        'stop_when_page_hidden' => true,

        'stop_on_terminal_status' => true,

    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */

    'notifications' => [

        'payment_confirmed' => true,

        'payment_failed' => true,

        'payment_expired' => true,

        'refund_requested' => true,

        'refund_approved' => true,

        'refund_completed' => true,

        'admin_review_required' => true,

    ],

    

];