<?php

namespace App\Jobs;

use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\OrderSearchAttempt;
use App\Services\Firebase\PushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;

/**
 * Sends one push to one device and records the result on its delivery row.
 */
class SendPushJob implements ShouldQueue
{
    use Queueable;

    private const MAX_ATTEMPTS = 3;

    private const RETRY_SECONDS = 30;

    public int $tries = 3;

    /**
     * @param  array<string, string>  $data
     */
    public function __construct(
        public readonly int $deliveryId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data,
    ) {}

    public function handle(PushSender $sender): void
    {
        $delivery = NotificationDelivery::query()->with('deviceToken')->find($this->deliveryId);
        if (! $delivery || $delivery->status !== 'queued') {
            return;
        }

        // Signed out, or the token now belongs to another account.
        if ((int) $delivery->deviceToken?->user_id !== (int) $delivery->user_id) {
            $delivery->update(['status' => 'skipped', 'error_message' => 'Device is no longer registered']);

            return;
        }

        // A new-order push that waited in the queue is useless once the search is over.
        $attemptId = $this->data['attempt_id'] ?? null;
        if ($attemptId && OrderSearchAttempt::query()->find($attemptId)?->isSearching() !== true) {
            $delivery->update(['status' => 'skipped', 'error_message' => 'The search has ended']);

            return;
        }

        $delivery->increment('attempts');

        try {
            $accepted = $sender->send($delivery->deviceToken, $this->title, $this->body, $this->data);
            $delivery->update($accepted
                ? ['status' => 'sent', 'sent_at' => now(), 'error_message' => null]
                : ['status' => 'invalid_token', 'error_message' => 'FCM rejected the device token']);
        } catch (\Throwable $e) {
            $this->recordFailure($delivery, $e);
        }
    }

    private function recordFailure(NotificationDelivery $delivery, \Throwable $e): void
    {
        // The notification is already saved in the app inbox.
        Log::warning('Firebase push failed', ['delivery_id' => $delivery->id, 'error' => $e->getMessage()]);

        $isPermanent = $e instanceof RequestException && in_array($e->response->status(), [400, 403, 404], true);
        $willRetry = ! $isPermanent && $delivery->attempts < self::MAX_ATTEMPTS;

        $delivery->update([
            'status' => $willRetry ? 'queued' : 'failed',
            'error_message' => mb_substr($e->getMessage(), 0, 500),
        ]);

        if ($willRetry) {
            self::dispatch($this->deliveryId, $this->title, $this->body, $this->data)
                ->delay(self::RETRY_SECONDS * $delivery->attempts);

            return;
        }

        if ($delivery->campaign_id) {
            NotificationCampaign::query()->find($delivery->campaign_id)?->refreshDeliveryCounts();
        }
    }
}
