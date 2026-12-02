<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {

            $table->id();

            $table->uuid('public_id')->unique();

            $table->string('idempotency_key', 150)
                ->unique();

            $table->foreignId('product_variant_id')
                ->constrained('product_variants')
                ->restrictOnDelete();

            $table->foreignId('order_id')
                ->nullable()
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('order_item_id')
                ->nullable()
                ->constrained('order_items')
                ->restrictOnDelete();

            $table->foreignId('inventory_reservation_id')
                ->nullable()
                ->constrained('inventory_reservations')
                ->restrictOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Inventory snapshot
            |--------------------------------------------------------------------------
            */

            $table->string('product_name', 255);

            $table->string('variant_sku', 150)
                ->nullable();

            $table->string('color', 100)
                ->nullable();

            $table->string('size', 50)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Movement information
            |--------------------------------------------------------------------------
            */

            $table->string('type', 50);

            $table->bigInteger('stock_change')
                ->default(0);

            $table->bigInteger('reserved_change')
                ->default(0);

            $table->unsignedInteger('stock_before');

            $table->unsignedInteger('stock_after');

            $table->unsignedInteger('reserved_before');

            $table->unsignedInteger('reserved_after');

            /*
            |--------------------------------------------------------------------------
            | Audit information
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

            $table->text('reason')
                ->nullable();

            $table->json('metadata')
                ->nullable();

            $table->timestamp('created_at')
                ->useCurrent();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->index(
                ['product_variant_id', 'created_at'],
                'inventory_movement_variant_index'
            );

            $table->index(
                ['type', 'created_at'],
                'inventory_movement_type_index'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};