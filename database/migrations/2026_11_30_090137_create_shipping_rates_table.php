<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_rates', function (Blueprint $table) {

            $table->id();

            $table->foreignId('shipping_zone_id')
                ->constrained('shipping_zones')
                ->cascadeOnDelete();

            $table->string('name', 100);

            $table->string('code', 100);

            $table->text('description')->nullable();

            $table->char('currency', 3)->default('NGN');

            $table->unsignedBigInteger('amount_minor')->default(0);

            $table->unsignedSmallInteger('delivery_days_min')
                ->nullable();

            $table->unsignedSmallInteger('delivery_days_max')
                ->nullable();

            $table->unsignedBigInteger('minimum_order_minor')
                ->nullable();

            $table->unsignedBigInteger('maximum_order_minor')
                ->nullable();

            $table->unsignedInteger('sort_order')->default(0);

            $table->boolean('is_active')->default(false);

            $table->timestamps();

            $table->unique(
                ['shipping_zone_id', 'code'],
                'shipping_rate_unique'
            );

            $table->index(
                ['shipping_zone_id', 'is_active']
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_rates');
    }
};