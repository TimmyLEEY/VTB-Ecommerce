<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {

            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Event identification
            |--------------------------------------------------------------------------
            */

            $table->uuid('public_id')->unique();

            $table->string('idempotency_key', 191)
                ->unique();

            $table->foreignId('payment_id')
                ->constrained('payments')
                ->restrictOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Event information
            |--------------------------------------------------------------------------
            */

            $table->string('event_type', 80);

            $table->string('source', 40)
                ->default('system');

            $table->string('previous_status', 40)
                ->nullable();

            $table->string('new_status', 40)
                ->nullable();

            $table->string('provider_status', 50)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Financial snapshots
            |--------------------------------------------------------------------------
            */

            $table->char('currency', 3)
                ->default('NGN');

            $table->unsignedBigInteger('expected_amount_minor')
                ->nullable();

            $table->unsignedBigInteger('received_amount_minor')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Actor information
            |--------------------------------------------------------------------------
            */

            $table->foreignId('performed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('actor_type', 30)
                ->default('system');

            $table->string('actor_name', 150)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Event description
            |--------------------------------------------------------------------------
            */

            $table->string('title', 150);

            $table->text('description')
                ->nullable();

            $table->text('customer_message')
                ->nullable();

            $table->boolean('is_customer_visible')
                ->default(false);

            /*
            |--------------------------------------------------------------------------
            | Gateway and request tracking
            |--------------------------------------------------------------------------
            */

            $table->string('provider_event_id', 150)
                ->nullable();

            $table->uuid('correlation_id')
                ->nullable();

            $table->json('metadata')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Event timestamps
            |--------------------------------------------------------------------------
            */

            $table->dateTime('occurred_at')
                ->nullable();

            $table->timestamp('created_at')
                ->useCurrent();

            /*
            |--------------------------------------------------------------------------
            | Database indexes
            |--------------------------------------------------------------------------
            */

            $table->index(
                ['payment_id', 'created_at'],
                'payment_events_payment_date_index'
            );

            $table->index(
                ['event_type', 'created_at'],
                'payment_events_type_date_index'
            );

            $table->index(
                ['source', 'created_at'],
                'payment_events_source_date_index'
            );

            $table->index(
                ['payment_id', 'is_customer_visible'],
                'payment_events_visibility_index'
            );

            $table->index('provider_event_id');

            $table->index('correlation_id');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};