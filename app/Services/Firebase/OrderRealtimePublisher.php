<?php

namespace App\Services\Firebase;

use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\OrderRealtimeState;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Mirrors the live state of one order to Realtime Database.
 *
 * MySQL stays the source of truth. The state and the chat signal are separate nodes, so an app
 * downloads only what it listens to. Chat text and captain positions are never sent.
 */
class OrderRealtimePublisher
{
    public function __construct(private readonly FirebaseCredentials $credentials) {}

    /**
     * Sends only the parts that changed. One publish per order runs at a time and reads the current
     * data, so a late or repeated call cannot put an older state over a newer one.
     */
    public function publish(int $orderId): void
    {
        Cache::lock("realtime:order:{$orderId}", 30)->block(5, function () use ($orderId): void {
            $saved = OrderRealtimeState::query()->find($orderId);
            // The version is read before the data: a change after this line gets its own publish.
            if (! $saved || $saved->published_version >= $saved->version || ! ($order = Order::query()->find($orderId))) {
                return;
            }

            $parts = [
                "order_members/{$order->public_id}" => $this->members($order),
                "orders/{$order->public_id}/state" => $this->state($order),
                "orders/{$order->public_id}/chat" => ['last_message_id' => OrderMessage::query()->where('order_id', $order->id)->max('id')],
            ];
            $before = $saved->published_json ?? [];
            // JSON columns do not keep key order, so this compares by key and value only.
            $changed = array_filter($parts, fn (array $part, string $path) => ($before[$path] ?? null) != $part, ARRAY_FILTER_USE_BOTH);

            if ($changed !== []) {
                if ($before === []) {
                    // Clears the single-node layout that older versions wrote.
                    foreach (['status', 'status_changed_at', 'last_message_id', 'location'] as $old) {
                        $changed["orders/{$order->public_id}/{$old}"] = null;
                    }
                }
                $statePath = "orders/{$order->public_id}/state";
                if (isset($changed[$statePath])) {
                    $changed[$statePath]['version'] = $saved->version;
                }
                $this->send($changed);
            }

            OrderRealtimeState::query()->whereKey($orderId)->update([
                'published_version' => $saved->version,
                'published_json' => json_encode($parts),
                'last_error' => null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function send(array $changes): void
    {
        Http::withToken($this->credentials->accessToken())
            ->timeout((int) config('firebase.timeout_seconds'))
            ->patch($this->credentials->databaseUrl().'/.json?print=silent', $changes)
            ->throw();
    }

    /**
     * Read again on every publish, so a reassigned captain or a suspended account loses access.
     *
     * @return array<string, true>
     */
    private function members(Order $order): array
    {
        return User::query()
            ->whereIn('id', array_filter([$order->customer_user_id, $order->currentAssignment()?->captain_user_id]))
            ->where('status', 'active')
            ->pluck('public_id')
            ->mapWithKeys(fn (string $publicId) => [$publicId => true])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function state(Order $order): array
    {
        return [
            'status' => $order->status,
            'status_changed_at' => $order->status_changed_at?->toIso8601String(),
            'assignment_status' => $order->currentAssignment()?->status,
            'search_attempt' => $order->latestSearchAttempt?->attempt_no,
            'open_offers' => Offer::query()->where('order_id', $order->id)->where('status', 'pending')->count(),
        ];
    }
}
