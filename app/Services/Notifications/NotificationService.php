<?php

namespace App\Services\Notifications;

use App\Models\AppNotification;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;

class NotificationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Saves the notification in the app inbox and pushes it to the user's devices.
     *
     * @param  array<string, mixed>|null  $data
     */
    public function notifyUser(User $user, string $title, string $body, ?string $category = null, ?array $data = null): AppNotification
    {
        return AppNotification::query()->create([
            'user_id' => $user->id,
            'title' => $title,
            'body' => $body,
            'is_read' => false,
            'channel' => 'both',
            'category' => $category,
            'data_json' => $data,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  Collection<int, User>|iterable<User>  $users
     * @param  array<string, mixed>|null  $data
     */
    public function broadcast(iterable $users, string $title, string $body, int $adminId, ?string $category = 'promotions', ?array $data = null): int
    {
        $count = 0;
        foreach ($users as $user) {
            $this->notifyUser($user, $title, $body, $category, $data);
            $count++;
        }

        $this->audit->log(
            action: 'notifications.broadcast',
            entityType: 'notification_campaign',
            entityId: (string) now()->timestamp,
            after: ['count' => $count, 'title' => $title],
            actorAdminId: $adminId,
        );

        return $count;
    }

    public function markRead(User $user, int $notificationId): void
    {
        AppNotification::query()
            ->where('user_id', $user->id)
            ->where('id', $notificationId)
            ->update(['is_read' => true]);
    }

    public function markAllRead(User $user): void
    {
        AppNotification::query()
            ->where('user_id', $user->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);
    }
}
