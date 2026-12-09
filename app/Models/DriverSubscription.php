<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverSubscription extends Model
{
    protected $fillable = [
        'captain_user_id',
        'plan_id',
        'status',
        'price_paid_sar',
        'starts_at',
        'ends_at',
        'auto_renew',
        'payment_ref',
        'renewal_notified_at',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'price_paid_sar' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'auto_renew' => 'boolean',
            'renewal_notified_at' => 'datetime',
        ];
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
