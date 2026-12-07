<?php

namespace App\Console\Commands;

use App\Services\Zakat\MetalPriceService;
use Illuminate\Console\Command;

class SyncMetalPrices extends Command
{
    protected $signature = 'zakat:sync-metal-prices';

    protected $description = "Read today's gold and silver prices from BAJUS for the Zakat calculator";

    public function handle(MetalPriceService $prices): int
    {
        $table = $prices->sync($reason);
        if ($table === null) {
            $this->warn("Prices not updated ({$reason}); the previous prices stay in place.");

            return self::SUCCESS;
        }

        $this->info("Gold 22K {$table['gold']['22k']}/g, silver 22K {$table['silver']['22k']}/g.");

        return self::SUCCESS;
    }
}
