<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {

            $table->id();

            // Registered customer.
            $table->foreignId('user_id')
                ->nullable()
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();

            // Guest shopping bag identifier.
            $table->string('session_token', 64)
                ->nullable()
                ->unique();

            $table->timestamps();

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};
