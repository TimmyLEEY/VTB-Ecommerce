<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {

            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('product_id')
                ->nullable()
                ->constrained('products')
                ->nullOnDelete();

            $table->foreignId('product_variant_id')
                ->nullable()
                ->constrained('product_variants')
                ->nullOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Product snapshot
            |--------------------------------------------------------------------------
            */

            $table->string('product_name', 255);

            $table->string('product_slug', 255)
                ->nullable();

            $table->string('product_sku', 150)
                ->nullable();

            $table->string('variant_sku', 150)
                ->nullable();

            $table->string('category_name', 150)
                ->nullable();

            $table->string('collection_name', 150)
                ->nullable();

            $table->string('color', 100)
                ->nullable();

            $table->string('color_hex', 20)
                ->nullable();

            $table->string('size', 50)
                ->nullable();

            $table->string('image_path', 2048)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Purchase information
            |--------------------------------------------------------------------------
            */

            $table->unsignedInteger('quantity');

            $table->unsignedBigInteger('unit_price_minor');

            $table->unsignedBigInteger('original_unit_price_minor')
                ->nullable();

            $table->unsignedBigInteger('subtotal_minor');

            $table->unsignedBigInteger('discount_minor')
                ->default(0);

            $table->unsignedBigInteger('total_minor');

            $table->unsignedInteger('refunded_quantity')
                ->default(0);

            $table->unsignedBigInteger('refunded_minor')
                ->default(0);

            $table->timestamps();

            $table->index('product_id');

            $table->index('product_variant_id');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};