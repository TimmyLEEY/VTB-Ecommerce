<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TestingEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_uses_testing_environment(): void
    {
        $this->assertTrue(
            app()->environment('testing')
        );
    }

    public function test_database_is_isolated(): void
    {
        $this->assertSame(
            'mysql',
            DB::connection()->getDriverName()
        );

        $this->assertSame(
            'vtb_testing',
            DB::connection()->getDatabaseName()
        );
    }

    public function test_required_checkout_tables_exist(): void
    {
        $tables = [

            'users',
            'products',
            'product_variants',
            'carts',
            'cart_items',
            'orders',
            'order_items',
            'order_addresses',
            'payments',
            'payment_events',
            'inventory_reservations',
            'inventory_movements',
            'order_status_histories',

        ];

        foreach ($tables as $table) {

            $this->assertTrue(

                Schema::hasTable($table),

                "Required table missing: {$table}"

            );
        }
    }

    public function test_post_payment_columns_exist(): void
    {
        $columns = [

            'cart_snapshot',
            'cart_cleaned_at',
            'confirmation_email_sent_at',
            'confirmation_email_claimed_at',
            'confirmation_email_next_attempt_at',
            'confirmation_email_attempts',
            'confirmation_email_error',

        ];

        foreach ($columns as $column) {

            $this->assertTrue(

                Schema::hasColumn('orders', $column),

                "Required order column missing: {$column}"

            );
        }
    }

    public function test_real_email_delivery_is_disabled(): void
    {
        $this->assertSame(
            'array',
            config('mail.default')
        );
    }

    public function test_paystack_uses_fake_credentials(): void
    {
        $this->assertSame(
            'test',
            env('PAYSTACK_ENVIRONMENT')
        );

        $this->assertSame(
            'sk_test_fake',
            env('PAYSTACK_SECRET_KEY')
        );
    }
}