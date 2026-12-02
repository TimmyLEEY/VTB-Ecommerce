<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_reservations', function (Blueprint $table) {

            $table->id();

            $table->uuid('public_id')->unique();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('order_item_id')
                ->constrained('order_items')
                ->restrictOnDelete();

            $table->foreignId('product_variant_id')
                ->constrained('product_variants')
                ->restrictOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Reservation information
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('quantity');

            $table->string('status', 40)
                ->default('active');

            $table->dateTime('reserved_at');

            $table->dateTime('expires_at');

            $table->dateTime('consumed_at')
                ->nullable();

            $table->dateTime('released_at')
                ->nullable();

            $table->text('release_reason')
                ->nullable();

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | Database constraints
            |--------------------------------------------------------------------------
            */

            $table->unique(
                'order_item_id',
                'inventory_reservation_order_item_unique'
            );

            $table->index(
                ['status', 'expires_at'],
                'inventory_reservation_expiry_index'
            );

            $table->index(
                ['product_variant_id', 'status'],
                'inventory_reservation_variant_index'
            );

            $table->index(
                ['order_id', 'status'],
                'inventory_reservation_order_index'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_reservations');
    }
};