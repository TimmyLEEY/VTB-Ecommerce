<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {

    $this->comment(
        Inspiring::quote()
    );

})->purpose(
    'Display an inspiring quote'
);

/*
|--------------------------------------------------------------------------
| Automatic Order Expiry
|--------------------------------------------------------------------------
*/

Schedule::command('orders:expire-unpaid')

    ->everyMinute()

    ->withoutOverlapping(10);

/*
|--------------------------------------------------------------------------
| Automatic Paystack Reconciliation
|--------------------------------------------------------------------------
*/

Schedule::command('payments:reconcile --limit=10')

    ->everyMinute()

    ->withoutOverlapping(15);

/*
|--------------------------------------------------------------------------
| Confirmed Order Processing
|--------------------------------------------------------------------------
*/

Schedule::command('orders:process-confirmed --limit=20')

    ->everyMinute()

    ->withoutOverlapping(30);