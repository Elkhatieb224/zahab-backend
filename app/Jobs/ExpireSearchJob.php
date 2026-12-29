<?php

namespace App\Jobs;

use App\Services\Dispatch\OrderDispatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ends one attempt on time. It names the attempt, so it never touches a later one of the same order.
 */
class ExpireSearchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(public readonly int $attemptId) {}

    public function handle(OrderDispatchService $dispatch): void
    {
        $dispatch->expire($this->attemptId);
    }
}
