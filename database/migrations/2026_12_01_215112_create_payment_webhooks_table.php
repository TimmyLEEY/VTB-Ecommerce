<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_webhooks', function (Blueprint $table) {

            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Webhook identification
            |--------------------------------------------------------------------------
            */

            $table->uuid('public_id')->unique();

            $table->char('idempotency_key', 64)
                ->unique();

            /*
            |--------------------------------------------------------------------------
            | Payment relationship
            |--------------------------------------------------------------------------
            |
            | A webhook may arrive before its corresponding
            | payment has been identified.
            |
            */

            $table->foreignId('payment_id')
                ->nullable()
                ->constrained('payments')
                ->restrictOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Payment provider
            |--------------------------------------------------------------------------
            */

            $table->string('provider', 30)
                ->default('paystack');

            $table->string('environment', 10);

            $table->string('merchant_account', 100);

            /*
            |--------------------------------------------------------------------------
            | Event identification
            |--------------------------------------------------------------------------
            */

            $table->string('event_type', 100);

            $table->string('provider_event_id', 150)
                ->nullable();

            $table->string('payment_reference', 150)
                ->nullable();

            $table->unsignedBigInteger('provider_transaction_id')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Webhook security
            |--------------------------------------------------------------------------
            */

            $table->boolean('signature_verified')
                ->default(false);

            $table->string('signature_method', 50)
                ->nullable();

            $table->string('signing_key_id', 100)
                ->nullable();

            $table->dateTime('signature_timestamp')
                ->nullable();

            $table->char('payload_hash', 64);

            /*
            |--------------------------------------------------------------------------
            | Webhook payload
            |--------------------------------------------------------------------------
            |
            | The application will retain only necessary,
            | sanitized payment information.
            |
            | The payload will be encrypted by the model.
            |
            */

            $table->longText('payload')
                ->nullable();

            $table->json('metadata')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Processing status
            |--------------------------------------------------------------------------
            */

            $table->string('status', 40)
                ->default('received');

            $table->unsignedInteger('processing_attempts')
                ->default(0);

            $table->unsignedInteger('delivery_count')
                ->default(1);

            $table->boolean('requires_review')
                ->default(false);

            $table->text('review_reason')
                ->nullable();

            $table->text('processing_error')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Processing lease
            |--------------------------------------------------------------------------
            |
            | Prevent multiple workers from processing the
            | same webhook simultaneously.
            |
            */

            $table->uuid('processing_token')
                ->nullable();

            $table->dateTime('processing_started_at')
                ->nullable();

            $table->dateTime('processing_lease_expires_at')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Webhook lifecycle timestamps
            |--------------------------------------------------------------------------
            */

            $table->dateTime('received_at');

            $table->dateTime('last_received_at')
                ->nullable();

            $table->dateTime('last_attempt_at')
                ->nullable();

            $table->dateTime('next_attempt_at')
                ->nullable();

            $table->dateTime('processed_at')
                ->nullable();

            $table->dateTime('failed_at')
                ->nullable();

            $table->dateTime('payload_purged_at')
                ->nullable();

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | Database indexes
            |--------------------------------------------------------------------------
            */

            $table->index(
                ['payment_id', 'created_at'],
                'webhooks_payment_date_index'
            );

            $table->index(
                ['event_type', 'received_at'],
                'webhooks_event_date_index'
            );

            $table->index(
                ['status', 'next_attempt_at'],
                'webhooks_retry_index'
            );

            $table->index(
                ['status', 'processing_lease_expires_at'],
                'webhooks_processing_lease_index'
            );

            $table->index(
                ['requires_review', 'received_at'],
                'webhooks_review_index'
            );

            $table->index(
                [
                    'provider',
                    'environment',
                    'merchant_account',
                    'payment_reference'
                ],
                'webhooks_merchant_reference_index'
            );

            $table->index(
                [
                    'provider',
                    'environment',
                    'merchant_account',
                    'provider_transaction_id'
                ],
                'webhooks_provider_transaction_index'
            );

            $table->index(
                'provider_event_id',
                'webhooks_provider_event_index'
            );

            $table->index(
                'payload_hash',
                'webhooks_payload_hash_index'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhooks');
    }
};