<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {

            $table->id();

            $table->string('order_number', 50)->unique();

            $table->uuid('public_id')->unique();

            $table->uuid('checkout_token')->unique();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Customer snapshot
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
            */

            $table->char('currency', 3)
                ->default('NGN');

            $table->unsignedBigInteger('subtotal_minor');

            $table->unsignedBigInteger('discount_minor')
                ->default(0);

            $table->unsignedBigInteger('shipping_fee_minor')
                ->default(0);

            $table->unsignedBigInteger('tax_minor')
                ->default(0);

            $table->unsignedBigInteger('total_minor');

            $table->unsignedBigInteger('paid_minor')
                ->default(0);

            $table->unsignedBigInteger('refunded_minor')
                ->default(0);

            $table->unsignedInteger('item_count')
                ->default(0);

            /*
            |--------------------------------------------------------------------------
            | Delivery snapshot
            |--------------------------------------------------------------------------
            */

            $table->string('shipping_mode', 30)
                ->default('manual');

            $table->foreignId('shipping_zone_id')
                ->nullable()
                ->constrained('shipping_zones')
                ->nullOnDelete();

            $table->foreignId('shipping_rate_id')
                ->nullable()
                ->constrained('shipping_rates')
                ->nullOnDelete();

            $table->string('shipping_zone_name', 150)
                ->nullable();

            $table->string('shipping_method', 150)
                ->nullable();

            $table->text('shipping_message')
                ->nullable();

            $table->unsignedSmallInteger('delivery_days_min')
                ->nullable();

            $table->unsignedSmallInteger('delivery_days_max')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Order and payment statuses
            |--------------------------------------------------------------------------
            */

            $table->string('status', 40)
                ->default('awaiting_payment');

            $table->string('payment_status', 40)
                ->default('unpaid');

            $table->string('fulfillment_status', 40)
                ->default('unfulfilled');

            /*
            |--------------------------------------------------------------------------
            | Delivery tracking
            |--------------------------------------------------------------------------
            */

            $table->string('courier_name', 150)
                ->nullable();

            $table->string('tracking_number', 150)
                ->nullable();

            $table->string('tracking_url', 2048)
                ->nullable();

            $table->text('customer_note')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Order lifecycle
            |--------------------------------------------------------------------------
            */

            $table->timestamp('expires_at')->nullable();

            $table->timestamp('paid_at')->nullable();

            $table->timestamp('confirmed_at')->nullable();

            $table->timestamp('processing_at')->nullable();

            $table->timestamp('packed_at')->nullable();

            $table->timestamp('shipped_at')->nullable();

            $table->timestamp('delivered_at')->nullable();

            $table->timestamp('cancelled_at')->nullable();

            $table->text('cancellation_reason')
                ->nullable();

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | Database indexes
            |--------------------------------------------------------------------------
            */

            $table->index(['user_id', 'created_at']);

            $table->index(['status', 'created_at']);

            $table->index(['payment_status', 'created_at']);

            $table->index(['fulfillment_status', 'created_at']);

            $table->index(['status', 'expires_at']);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};