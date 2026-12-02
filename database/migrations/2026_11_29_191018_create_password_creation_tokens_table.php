<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_creation_tokens', function (Blueprint $table) {

            $table->id();

            $table->foreignId('user_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();

            $table->string('token_hash', 64)
                ->unique();

            $table->string('session_hash', 64);

            $table->unsignedBigInteger('security_version');

            $table->timestamp('expires_at');

            $table->timestamps();

            $table->index('expires_at');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_creation_tokens');
    }
};