<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {

            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Refund identification
            |--------------------------------------------------------------------------
            */

            $table->uuid('public_id')->unique();

            $table->string('reference', 150)
                ->unique();

            $table->uuid('idempotency_key')
                ->unique();

            /*
            |--------------------------------------------------------------------------
            | Order and payment relationships
            |--------------------------------------------------------------------------
            */

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('payment_id')
                ->constrained('payments')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Payment provider
            |--------------------------------------------------------------------------
            */

            $table->string('provider', 30)
                ->default('paystack');

            $table->string('environment', 10);

            $table->string('merchant_account', 100);

            $table->unsignedBigInteger('provider_refund_id')
                ->nullable();

            $table->string('provider_status', 50)
                ->nullable();

            $table->string('provider_reference', 150)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Refund financial information
            |--------------------------------------------------------------------------
            |
            | All monetary values are stored in minor units.
            | NGN amounts are stored in kobo.
            |
            */

            $table->char('currency', 3)
                ->default('NGN');

            $table->unsignedBigInteger('amount_minor');

            $table->unsignedBigInteger('refunded_minor')
                ->default(0);

            $table->string('refund_type', 30);

            /*
            |--------------------------------------------------------------------------
            | Refund status
            |--------------------------------------------------------------------------
            */

            $table->string('status', 40)
                ->default('requested');

            $table->boolean('requires_review')
                ->default(false);

            $table->text('review_reason')
                ->nullable();

            $table->text('failure_reason')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Refund reason and notes
            |--------------------------------------------------------------------------
            */

            $table->text('reason');

            $table->text('customer_note')
                ->nullable();

            $table->text('internal_note')
                ->nullable();

            $table->text('gateway_response')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Refund authorization
            |--------------------------------------------------------------------------
            */

            $table->foreignId('requested_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('rejected_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('requested_by_name', 150)
                ->nullable();

            $table->string('approved_by_name', 150)
                ->nullable();

            $table->text('rejection_reason')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Refund lifecycle timestamps
            |--------------------------------------------------------------------------
            */

            $table->dateTime('requested_at');

            $table->dateTime('approved_at')
                ->nullable();

            $table->dateTime('rejected_at')
                ->nullable();

            $table->dateTime('submission_started_at')
                ->nullable();

            $table->dateTime('submitted_at')
                ->nullable();

            $table->dateTime('processing_at')
                ->nullable();

            $table->dateTime('processed_at')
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
            | Refund reconciliation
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
                [
                    'provider',
                    'environment',
                    'merchant_account',
                    'provider_refund_id'
                ],
                'refunds_provider_refund_unique'
            );

            /*
            |--------------------------------------------------------------------------
            | Database indexes
            |--------------------------------------------------------------------------
            */

            $table->index(
                ['order_id', 'status'],
                'refunds_order_status_index'
            );

            $table->index(
                ['payment_id', 'status'],
                'refunds_payment_status_index'
            );

            $table->index(
                ['user_id', 'created_at'],
                'refunds_customer_date_index'
            );

            $table->index(
                ['status', 'created_at'],
                'refunds_status_date_index'
            );

            $table->index(
                ['status', 'next_verification_at'],
                'refunds_reconciliation_index'
            );

            $table->index(
                ['requires_review', 'created_at'],
                'refunds_review_index'
            );

            $table->index(
                [
                    'provider',
                    'environment',
                    'merchant_account',
                    'status'
                ],
                'refunds_merchant_status_index'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};