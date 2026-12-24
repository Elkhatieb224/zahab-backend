<?php

namespace App\Console\Commands;

use App\Services\Offers\OfferService;
use Illuminate\Console\Command;

class ExpireOfferWindowsCommand extends Command
{
    protected $signature = 'zahab:expire-offers';

    protected $description = 'Cancel waiting orders whose offer window has expired';

    public function handle(OfferService $offers): int
    {
        $count = $offers->expireStaleWaitingOrders();
        $this->info("Expired {$count} order(s).");

        return self::SUCCESS;
    }
}
