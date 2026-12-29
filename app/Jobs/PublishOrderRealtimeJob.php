<?php

namespace App\Jobs;

use App\Models\OrderRealtimeState;
use App\Services\Firebase\OrderRealtimePublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Safe to repeat: the publisher skips what Firebase already has.
 */
class PublishOrderRealtimeJob implements ShouldQueue
{
    use Queueable;

    private const RETRY_SECONDS = [5, 30, 120, 300];

    public int $tries = 5;

    public function __construct(public readonly int $orderId) {}

    public function handle(OrderRealtimePublisher $publisher): void
    {
        try {
            $publisher->publish($this->orderId);
        } catch (\Throwable $e) {
            Log::warning('Firebase order publish failed', ['order_id' => $this->orderId, 'attempt' => $this->attempts(), 'error' => $e->getMessage()]);
            OrderRealtimeState::query()->whereKey($this->orderId)->toBase()->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);

            $delay = self::RETRY_SECONDS[$this->attempts() - 1] ?? null;
            // fail() lists it in failed_jobs. zahab:publish-pending still delivers it later.
            $delay === null ? $this->fail($e) : $this->release($delay);
        }
    }
}
