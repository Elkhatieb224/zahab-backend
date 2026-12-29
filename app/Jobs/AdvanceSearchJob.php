<?php

namespace App\Jobs;

use App\Services\Dispatch\OrderDispatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs one search stage. Safe to repeat: a stage that is not due is skipped.
 */
class AdvanceSearchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 5;

    public function __construct(public readonly int $attemptId) {}

    public function handle(OrderDispatchService $dispatch): void
    {
        $dispatch->advance($this->attemptId);
    }
}
