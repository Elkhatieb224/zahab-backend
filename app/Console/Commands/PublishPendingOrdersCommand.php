<?php

namespace App\Console\Commands;

use App\Models\OrderRealtimeState;
use App\Services\Firebase\FirebaseCredentials;
use App\Services\Firebase\OrderRealtimePublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Publishes live updates that are still missing after a minute, for example after a long Firebase outage.
 */
class PublishPendingOrdersCommand extends Command
{
    protected $signature = 'zahab:publish-pending';

    protected $description = 'Publish order updates that did not reach Firebase';

    public function handle(FirebaseCredentials $credentials, OrderRealtimePublisher $publisher): int
    {
        if (! $credentials->isConfigured()) {
            return self::SUCCESS;
        }

        $orderIds = OrderRealtimeState::query()
            ->whereColumn('published_version', '<', 'version')
            ->where('updated_at', '<', now()->subMinute())
            ->oldest('updated_at')
            ->limit(50)
            ->pluck('order_id');

        foreach ($orderIds as $orderId) {
            try {
                $publisher->publish($orderId);
            } catch (\Throwable $e) {
                // Firebase is still down, so the rest would fail too. The next run tries again.
                Log::error('Pending Firebase publish failed', ['order_id' => $orderId, 'waiting' => $orderIds->count(), 'error' => $e->getMessage()]);

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
