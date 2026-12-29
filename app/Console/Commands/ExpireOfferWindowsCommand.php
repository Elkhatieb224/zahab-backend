<?php

namespace App\Console\Commands;

use App\Services\Dispatch\OrderDispatchService;
use Illuminate\Console\Command;

class ExpireOfferWindowsCommand extends Command
{
    protected $signature = 'zahab:expire-offers';

    protected $description = 'Run search stages that are due and end searches whose time is over';

    public function handle(OrderDispatchService $dispatch): int
    {
        $this->info("Expired {$dispatch->processDue()} order(s).");

        return self::SUCCESS;
    }
}
