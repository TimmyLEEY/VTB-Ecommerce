<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_zone_locations', function (Blueprint $table) {

            $table->id();

            $table->foreignId('shipping_zone_id')
                ->constrained('shipping_zones')
                ->cascadeOnDelete();

            $table->char('country_code', 2);

            $table->string('state', 100)->default('');

            $table->string('city', 100)->default('');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->unique(
                [
                    'shipping_zone_id',
                    'country_code',
                    'state',
                    'city'
                ],
                'shipping_location_unique'
            );

            $table->index(
                ['country_code', 'state', 'city'],
                'shipping_location_lookup'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_zone_locations');
    }
};