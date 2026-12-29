<?php

namespace App\Services\Firebase;

use App\Enums\OrderStatus;
use App\Jobs\PublishOrderRealtimeJob;
use App\Jobs\SendPushJob;
use App\Models\AppNotification;
use App\Models\Assignment;
use App\Models\DeviceToken;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderMessage;
use App\Models\OrderRealtimeState;
use App\Models\User;

/**
 * Turns model events into queued Firebase work, so no API request waits for Firebase.
 * Does nothing until Firebase is configured.
 */
class FirebaseDispatcher
{
    public function __construct(private readonly FirebaseCredentials $credentials) {}

    public static function registerModelEvents(): void
    {
        Order::updated(function (Order $order): void {
            if ($order->wasChanged('status')) {
                app(self::class)->publishOrder($order->id);
            }
        });
        Assignment::saved(fn (Assignment $assignment) => app(self::class)->publishOrder($assignment->order_id));
        Offer::saved(fn (Offer $offer) => app(self::class)->publishOrder($offer->order_id));
        OrderMessage::created(fn (OrderMessage $message) => app(self::class)->messageCreated($message));
        AppNotification::created(fn (AppNotification $notification) => app(self::class)->notificationCreated($notification));
        User::updated(function (User $user): void {
            if ($user->wasChanged('status')) {
                app(self::class)->accountStatusChanged($user);
            }
        });
    }

    public function publishOrder(int $orderId): void
    {
        if ($this->credentials->isConfigured()) {
            OrderRealtimeState::markChanged($orderId);
            PublishOrderRealtimeJob::dispatch($orderId)->afterCommit();
        }
    }

    /**
     * Rewrites who can read the user's open orders, so a suspended account loses access.
     */
    public function accountStatusChanged(User $user): void
    {
        if (! $this->credentials->isConfigured()) {
            return;
        }

        Order::query()
            ->whereNotIn('status', [OrderStatus::Delivered->value, OrderStatus::Cancelled->value])
            ->where(fn ($query) => $query
                ->where('customer_user_id', $user->id)
                ->orWhereIn('id', Assignment::query()->where('captain_user_id', $user->id)->select('order_id')))
            ->pluck('id')
            ->each(fn (int $orderId) => $this->publishOrder($orderId));
    }

    public function messageCreated(OrderMessage $message): void
    {
        if (! $this->credentials->isConfigured()) {
            return;
        }

        $this->publishOrder($message->order_id);

        $order = Order::query()->with('assignment')->find($message->order_id);
        $recipientId = $message->sender_actor === 'customer'
            ? $order?->currentAssignment()?->captain_user_id
            : $order?->customer_user_id;

        if ($order && $recipientId) {
            // The text itself stays in our API, so it never shows on a lock screen.
            $this->push((int) $recipientId, 'رسالة جديدة', 'وصلتك رسالة جديدة بخصوص الطلب', [
                'category' => 'chat',
                'order_id' => $order->public_id,
                'push_id' => "m{$message->id}",
            ]);
        }
    }

    public function notificationCreated(AppNotification $notification): void
    {
        if ($notification->channel === 'in_app') {
            return;
        }

        $this->push(
            (int) $notification->user_id,
            (string) $notification->title,
            (string) $notification->body,
            array_merge($notification->data_json ?? [], [
                'category' => $notification->category,
                'notification_id' => $notification->id,
                'push_id' => "n{$notification->id}",
            ]),
            $notification,
        );
    }

    /**
     * Sends a failed campaign push again.
     */
    public function resend(NotificationDelivery $delivery): void
    {
        $notification = $delivery->notification;
        if (! $notification) {
            return;
        }

        $delivery->update(['status' => 'queued', 'attempts' => 0, 'error_message' => null]);

        SendPushJob::dispatch($delivery->id, (string) $notification->title, (string) $notification->body, $this->payload(
            array_merge($notification->data_json ?? [], [
                'category' => $notification->category,
                'notification_id' => $notification->id,
                'push_id' => "n{$notification->id}",
            ]),
        ))->afterCommit();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function push(int $userId, string $title, string $body, array $data, ?AppNotification $notification = null): void
    {
        if (! $this->credentials->isConfigured()) {
            return;
        }

        if (! User::query()->whereKey($userId)->where('status', 'active')->exists()) {
            return;
        }

        if (! NotificationPreference::allowsPush($userId, $data['category'] ?? null)) {
            return;
        }

        foreach (DeviceToken::query()->where('user_id', $userId)->pluck('id') as $deviceId) {
            $delivery = NotificationDelivery::query()->firstOrCreate(
                ['dedup_key' => "push:{$data['push_id']}:{$deviceId}"],
                [
                    'campaign_id' => $data['campaign_id'] ?? null,
                    'user_id' => $userId,
                    'notification_id' => $notification?->id,
                    'device_token_id' => $deviceId,
                    'channel' => 'push',
                    'status' => 'queued',
                    'attempts' => 0,
                ],
            );

            if ($delivery->wasRecentlyCreated) {
                SendPushJob::dispatch($delivery->id, $title, $body, $this->payload($data))->afterCommit();
            }
        }
    }

    /**
     * FCM only accepts string values in the data payload.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function payload(array $data): array
    {
        return array_map('strval', array_filter($data, 'is_scalar'));
    }
}
