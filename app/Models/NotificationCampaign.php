<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationCampaign extends Model
{
    protected $fillable = [
        'title_ar',
        'title_en',
        'body_ar',
        'body_en',
        'template_id',
        'audience_type',
        'filters_json',
        'status',
        'scheduled_at',
        'sent_at',
        'total_recipients',
        'sent_count',
        'failed_count',
        'read_count',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class, 'campaign_id');
    }

    /**
     * Sent counts recipients with a saved notification; failed includes failed pushes.
     */
    public function refreshDeliveryCounts(): void
    {
        $this->update([
            'sent_count' => $this->deliveries()->where('channel', 'in_app')->where('status', 'sent')->count(),
            'failed_count' => $this->deliveries()->where('status', 'failed')->count(),
        ]);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }
}
