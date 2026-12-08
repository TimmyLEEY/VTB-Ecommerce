<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {

            $table->timestamp('cart_cleaned_at')
                ->nullable();

            $table->timestamp('confirmation_email_sent_at')
                ->nullable();

            $table->timestamp('confirmation_email_claimed_at')
                ->nullable();

            $table->timestamp('confirmation_email_next_attempt_at')
                ->nullable();

            $table->unsignedInteger('confirmation_email_attempts')
                ->default(0);

            $table->string('confirmation_email_error', 255)
                ->nullable();

        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {

            $table->dropColumn([

                'cart_cleaned_at',

                'confirmation_email_sent_at',

                'confirmation_email_claimed_at',

                'confirmation_email_next_attempt_at',

                'confirmation_email_attempts',

                'confirmation_email_error',

            ]);

        });
    }
};