<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {

            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->string('label', 50);

            $table->string('recipient_name', 100);

            $table->string('phone', 16);

            $table->char('country_code', 2)
                ->default('NG');

            $table->string('state', 100)
                ->nullable();

            $table->string('city', 100);

            $table->string('address_line_1', 255);

            $table->string('address_line_2', 255)
                ->nullable();

            $table->string('postal_code', 20)
                ->nullable();

            $table->string('landmark', 255)
                ->nullable();

            $table->boolean('is_default')
                ->default(false);

            $table->unsignedBigInteger('default_owner_id')
                ->nullable()
                ->storedAs(
                    'CASE WHEN is_default = 1 THEN user_id ELSE NULL END'
                );

            $table->unique('default_owner_id');

            $table->timestamps();

            $table->index([
                'user_id',
                'is_default'
            ]);

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addresses');
    }
};