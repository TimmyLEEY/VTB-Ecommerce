<?php

namespace App\Console\Commands;

use App\Services\OrderExpiryService;
use Illuminate\Console\Command;

class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description =
        'Release safely expired unpaid order reservations';

    public function handle(
        OrderExpiryService $expiryService
    ): int {

        $expired = $expiryService
            ->expireOutstandingOrders();

        $this->info(

            "Expired orders processed: {$expired}"

        );

        return self::SUCCESS;
    }
}