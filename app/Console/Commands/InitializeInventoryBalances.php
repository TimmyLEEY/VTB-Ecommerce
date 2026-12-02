<?php

namespace App\Console\Commands;

use App\Models\ProductVariant;
use App\Services\InventoryService;
use Illuminate\Console\Command;
use Throwable;

class InitializeInventoryBalances extends Command
{
    protected $signature = 'inventory:initialize';

    protected $description =
        'Record opening inventory balances for product variants';

    public function handle(
        InventoryService $inventory
    ): int {

        $processed = 0;

        try {

            ProductVariant::query()
                ->chunkById(100, function ($variants) use (
                    $inventory,
                    &$processed
                ) {

                    foreach ($variants as $variant) {

                        $inventory->recordOpeningBalance(
                            $variant
                        );

                        $processed++;
                    }

                });

            $this->info(
                "Inventory balances initialized for {$processed} variants."
            );

            return self::SUCCESS;

        } catch (Throwable $exception) {

            report($exception);

            $this->error(
                'Inventory initialization failed.'
            );

            $this->error(
                $exception->getMessage()
            );

            return self::FAILURE;
        }
    }
}