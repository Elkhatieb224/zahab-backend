<?php

namespace App\Services\Notifications;

use App\Jobs\DispatchNotificationCampaignJob;
use App\Models\AppNotification;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CampaignService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Resolve recipient users based on audience_type & filters_json.
     *
     * @return Builder<User>
     */
    public function resolveAudienceQuery(string $audienceType, array $filters = []): Builder
    {
        $query = User::query();

        match ($audienceType) {
            'specific_customers' => $query->where('actor_type', 'customer')
                ->whereIn('id', array_map('intval', $filters['user_ids'] ?? [])),
            'all_customers' => $query->where('actor_type', 'customer'),
            'all_drivers' => $query->where('actor_type', 'captain'),
            'company_drivers' => $query->where('actor_type', 'captain')
                ->whereHas('captain', fn ($q) => $q->where('driver_type', 'company')),
            'independent_drivers' => $query->where('actor_type', 'captain')
                ->whereHas('captain', fn ($q) => $q->where('driver_type', 'independent')),
            'specific_drivers' => $query->where('actor_type', 'captain')
                ->whereIn('id', array_map('intval', $filters['user_ids'] ?? [])),
            default => $query, // all_users or custom_segment
        };

        if (! empty($filters['account_status'])) {
            $query->where('status', $filters['account_status']);
        }
        if (! empty($filters['registered_from'])) {
            $query->where('created_at', '>=', $filters['registered_from']);
        }
        if (! empty($filters['registered_to'])) {
            $query->where('created_at', '<=', $filters['registered_to']);
        }
        if (! empty($filters['active_within_days'])) {
            $query->where('last_login_at', '>=', now()->subDays((int) $filters['active_within_days']));
        }
        if (! empty($filters['service_area_id'])) {
            $areaId = (int) $filters['service_area_id'];
            $query->where(function ($q) use ($areaId) {
                $q->whereHas('customer', fn ($c) => $c->where('service_area_id', $areaId))
                    ->orWhereHas('captain', fn ($c) => $c->where('service_area_id', $areaId));
            });
        }
        if (! empty($filters['min_orders'])) {
            $min = (int) $filters['min_orders'];
            $query->whereHas('customer.orders', null, '>=', $min);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createAndDispatch(array $data, int $adminId): NotificationCampaign
    {
        $campaign = NotificationCampaign::query()->create([
            'title_ar' => $data['title_ar'],
            'title_en' => $data['title_en'] ?? null,
            'body_ar' => $data['body_ar'],
            'body_en' => $data['body_en'] ?? null,
            'template_id' => $data['template_id'] ?? null,
            'audience_type' => $data['audience_type'],
            'filters_json' => $data['filters_json'] ?? [],
            'status' => ! empty($data['scheduled_at']) ? 'scheduled' : 'sending',
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'created_by_admin_id' => $adminId,
        ]);

        $this->audit->log(
            action: 'notifications.campaign.create',
            entityType: 'notification_campaign',
            entityId: (string) $campaign->id,
            after: $campaign->only(['title_ar', 'audience_type', 'status']),
            actorAdminId: $adminId,
        );

        if (empty($data['scheduled_at'])) {
            if (config('queue.default') === 'sync') {
                $this->executeCampaign($campaign);
            } else {
                DispatchNotificationCampaignJob::dispatch($campaign->id);
            }
        }

        return $campaign->refresh();
    }

    public function executeCampaign(NotificationCampaign $campaign): NotificationCampaign
    {
        $users = $this->resolveAudienceQuery($campaign->audience_type, $campaign->filters_json ?? [])->get();

        $sent = 0;
        $failed = 0;

        foreach ($users as $user) {
            $dedupKey = "campaign:{$campaign->id}:user:{$user->id}";

            if (NotificationDelivery::query()->where('dedup_key', $dedupKey)->exists()) {
                continue;
            }

            try {
                DB::transaction(function () use ($campaign, $user, $dedupKey) {
                    $notif = AppNotification::query()->create([
                        'user_id' => $user->id,
                        'title' => $campaign->title_ar,
                        'body' => $campaign->body_ar,
                        'is_read' => false,
                        'channel' => 'in_app',
                        'category' => 'campaign',
                        'data_json' => [
                            'campaign_id' => $campaign->id,
                            'title_en' => $campaign->title_en,
                            'body_en' => $campaign->body_en,
                        ],
                        'created_at' => now(),
                    ]);

                    NotificationDelivery::query()->create([
                        'campaign_id' => $campaign->id,
                        'user_id' => $user->id,
                        'notification_id' => $notif->id,
                        'dedup_key' => $dedupKey,
                        'channel' => 'in_app',
                        'status' => 'sent',
                        'attempts' => 1,
                        'sent_at' => now(),
                    ]);
                });
                $sent++;
            } catch (\Throwable $e) {
                NotificationDelivery::query()->create([
                    'campaign_id' => $campaign->id,
                    'user_id' => $user->id,
                    'dedup_key' => $dedupKey,
                    'channel' => 'in_app',
                    'status' => 'failed',
                    'attempts' => 1,
                    'error_message' => substr($e->getMessage(), 0, 500),
                ]);
                $failed++;
            }
        }

        $campaign->update([
            'status' => $failed > 0 && $sent === 0 ? 'failed' : 'sent',
            'sent_at' => now(),
            'total_recipients' => $users->count(),
            'sent_count' => $sent,
            'failed_count' => $failed,
        ]);

        return $campaign->refresh();
    }

    public function retryFailed(NotificationCampaign $campaign, int $adminId): int
    {
        $failedDeliveries = NotificationDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', 'failed')
            ->get();

        $recovered = 0;

        foreach ($failedDeliveries as $delivery) {
            try {
                $notif = AppNotification::query()->create([
                    'user_id' => $delivery->user_id,
                    'title' => $campaign->title_ar,
                    'body' => $campaign->body_ar,
                    'is_read' => false,
                    'channel' => $delivery->channel,
                    'category' => 'campaign',
                    'data_json' => ['campaign_id' => $campaign->id],
                    'created_at' => now(),
                ]);

                $delivery->update([
                    'notification_id' => $notif->id,
                    'status' => 'sent',
                    'attempts' => $delivery->attempts + 1,
                    'error_message' => null,
                    'sent_at' => now(),
                ]);
                $recovered++;
            } catch (\Throwable $e) {
                $delivery->update([
                    'attempts' => $delivery->attempts + 1,
                    'error_message' => substr($e->getMessage(), 0, 500),
                ]);
            }
        }

        $campaign->update([
            'sent_count' => NotificationDelivery::query()->where('campaign_id', $campaign->id)->whereIn('status', ['sent', 'delivered', 'read'])->count(),
            'failed_count' => NotificationDelivery::query()->where('campaign_id', $campaign->id)->where('status', 'failed')->count(),
        ]);

        $this->audit->log(
            action: 'notifications.campaign.retry',
            entityType: 'notification_campaign',
            entityId: (string) $campaign->id,
            after: ['recovered' => $recovered],
            actorAdminId: $adminId,
        );

        return $recovered;
    }
}
