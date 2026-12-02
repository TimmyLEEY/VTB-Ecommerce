<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_settings', function (Blueprint $table) {

            $table->id();

            $table->string('key', 150)->unique();

            $table->longText('value')->nullable();

            $table->string('type', 30)->default('string');

            $table->string('group', 50)->default('general');

            $table->string('label', 150);

            $table->text('description')->nullable();

            $table->boolean('is_public')->default(false);

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index('group');

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_settings');
    }
};