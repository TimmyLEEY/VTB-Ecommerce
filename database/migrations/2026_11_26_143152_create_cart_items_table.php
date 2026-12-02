<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {

            $table->id();

            // Associated shopping bag.
            $table->foreignId('cart_id')
                ->constrained('carts')
                ->cascadeOnDelete();

            // Exact product colour and size.
            $table->foreignId('product_variant_id')
                ->constrained('product_variants')
                ->cascadeOnDelete();

            // Selected quantity.
            $table->unsignedInteger('quantity')
                ->default(1);

            // Prevent duplicate variants in the same cart.
            $table->unique([
                'cart_id',
                'product_variant_id'
            ]);

            $table->timestamps();

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
