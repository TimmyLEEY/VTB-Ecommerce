<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {

            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Payment identification
            |--------------------------------------------------------------------------
            */

            $table->uuid('public_id')->unique();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('reference', 150)->unique();

            $table->unsignedInteger('attempt_number');

            /*
            |--------------------------------------------------------------------------
            | Payment provider
            |--------------------------------------------------------------------------
            */

            $table->string('provider', 30)
                ->default('paystack');

            $table->string('environment', 10)
                ->default('test');

            $table->string('merchant_account', 100);

            $table->unsignedBigInteger('provider_transaction_id')
                ->nullable();

            $table->string('provider_status', 50)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Payment channels
            |--------------------------------------------------------------------------
            */

            $table->string('requested_channel', 50)
                ->nullable();

            $table->string('channel', 50)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Customer information snapshot
            |--------------------------------------------------------------------------
            */

            $table->string('customer_name', 150);

            $table->string('customer_email', 255);

            $table->string('customer_phone', 30)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Financial information
            |--------------------------------------------------------------------------
            |
            | All monetary values are stored in integer minor units.
            | NGN payments are stored in kobo.
            |
            */

            $table->char('currency', 3)
                ->default('NGN');

            $table->unsignedBigInteger('amount_minor');

            $table->unsignedBigInteger('paid_minor')
                ->default(0);

            $table->unsignedBigInteger('fee_minor')
                ->nullable();

            $table->unsignedBigInteger('refunded_minor')
                ->default(0);

            /*
            |--------------------------------------------------------------------------
            | Payment status
            |--------------------------------------------------------------------------
            */

            $table->string('status', 40)
                ->default('created');

            $table->boolean('requires_review')
                ->default(false);

            $table->text('review_reason')
                ->nullable();

            $table->text('failure_reason')
                ->nullable();

            $table->text('gateway_response')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Hosted payment checkout
            |--------------------------------------------------------------------------
            */

            $table->text('authorization_url')
                ->nullable();

            $table->text('access_code')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Bank transfer information
            |--------------------------------------------------------------------------
            |
            | Temporary account information returned by Paystack.
            | Account numbers will be encrypted at application level.
            |
            */

            $table->string('transfer_bank_name', 150)
                ->nullable();

            $table->text('transfer_account_number')
                ->nullable();

            $table->string('transfer_account_name', 150)
                ->nullable();

            $table->dateTime('transfer_expires_at')
                ->nullable();

            $table->text('transfer_display_message')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Payment lifecycle timestamps
            |--------------------------------------------------------------------------
            */

            $table->dateTime('initialization_started_at')
                ->nullable();

            $table->dateTime('initialized_at')
                ->nullable();

            $table->dateTime('expires_at')
                ->nullable();

            $table->dateTime('paid_at')
                ->nullable();

            $table->dateTime('verified_at')
                ->nullable();

            $table->dateTime('applied_at')
                ->nullable();

            $table->dateTime('failed_at')
                ->nullable();

            $table->dateTime('cancelled_at')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Payment reconciliation
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('verification_attempts')
                ->default(0);

            $table->dateTime('last_verification_at')
                ->nullable();

            $table->dateTime('next_verification_at')
                ->nullable();

            $table->text('last_verification_error')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Additional safe metadata
            |--------------------------------------------------------------------------
            */

            $table->json('metadata')
                ->nullable();

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | Unique constraints
            |--------------------------------------------------------------------------
            */

            $table->unique(
                ['order_id', 'attempt_number'],
                'payments_order_attempt_unique'
            );

            $table->unique(
                [
                    'provider',
                    'environment',
                    'merchant_account',
                    'provider_transaction_id'
                ],
                'payments_provider_transaction_unique'
            );

            /*
            |--------------------------------------------------------------------------
            | Database indexes
            |--------------------------------------------------------------------------
            */

            $table->index(
                ['order_id', 'status']
            );

            $table->index(
                ['user_id', 'created_at']
            );

            $table->index(
                ['status', 'created_at']
            );

            $table->index(
                ['status', 'next_verification_at'],
                'payments_reconciliation_index'
            );

            $table->index(
                ['status', 'expires_at']
            );

            $table->index(
                ['status', 'transfer_expires_at'],
                'payments_transfer_expiry_index'
            );

            $table->index(
                ['requires_review', 'created_at'],
                'payments_review_index'
            );

            $table->index(
                [
                    'provider',
                    'environment',
                    'merchant_account',
                    'status'
                ],
                'payments_merchant_status_index'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};