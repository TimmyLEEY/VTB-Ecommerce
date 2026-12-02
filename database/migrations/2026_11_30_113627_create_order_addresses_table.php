<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_addresses', function (Blueprint $table) {

            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->string('type', 30)
                ->default('shipping');

            $table->string('recipient_name', 150);

            $table->string('phone', 30);

            $table->char('country_code', 2);

            $table->string('country_name', 100)
                ->nullable();

            $table->string('state', 100)
                ->nullable();

            $table->string('city', 100);

            $table->string('address_line_1', 255);

            $table->string('address_line_2', 255)
                ->nullable();

            $table->string('postal_code', 30)
                ->nullable();

            $table->string('landmark', 255)
                ->nullable();

            $table->timestamps();

            $table->unique(
                ['order_id', 'type'],
                'order_address_type_unique'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_addresses');
    }
};