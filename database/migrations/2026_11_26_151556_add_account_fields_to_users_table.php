<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {

            // Google authentication
            $table->string('google_id')
                ->nullable()
                ->unique()
                ->after('email');

            // Customer profile
            $table->text('avatar')
                ->nullable()
                ->after('google_id');

            $table->string('phone', 30)
                ->nullable()
                ->after('avatar');

            // Account permissions
            $table->string('role', 30)
                ->default('customer')
                ->index()
                ->after('password');

            // Account status
            $table->boolean('is_active')
                ->default(true)
                ->after('role');

            // Login tracking
            $table->timestamp('last_login_at')
                ->nullable()
                ->after('is_active');

            // Google-only accounts do not require
            // a traditional password.
            $table->string('password')
                ->nullable()
                ->change();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Prevent rollback from breaking Google-only accounts.
        if (
            \Illuminate\Support\Facades\DB::table('users')
                ->whereNull('password')
                ->exists()
        ) {
            throw new \RuntimeException(
                'Cannot rollback while passwordless accounts exist.'
            );
        }

        Schema::table('users', function (Blueprint $table) {

            $table->dropUnique(['google_id']);

            $table->dropIndex(['role']);

            $table->dropColumn([
                'google_id',
                'avatar',
                'phone',
                'role',
                'is_active',
                'last_login_at',
            ]);

            $table->string('password')
                ->nullable(false)
                ->change();

        });
    }
};