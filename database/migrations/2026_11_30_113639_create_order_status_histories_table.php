<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_histories', function (Blueprint $table) {

            $table->id();

            $table->foreignId('order_id')
                ->constrained('orders')
                ->restrictOnDelete();

            $table->foreignId('changed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('actor_type', 30)
                ->default('system');

            $table->string('actor_name', 150)
                ->nullable();

            $table->string('status_type', 30);

            $table->string('previous_status', 40)
                ->nullable();

            $table->string('new_status', 40);

            $table->text('reason')
                ->nullable();

            $table->text('customer_message')
                ->nullable();

            $table->boolean('is_customer_visible')
                ->default(false);

            $table->json('metadata')
                ->nullable();

            $table->timestamp('created_at')
                ->useCurrent();

            $table->index(
                ['order_id', 'created_at'],
                'order_history_timeline'
            );

            $table->index(
                ['status_type', 'new_status'],
                'order_history_status'
            );

        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};