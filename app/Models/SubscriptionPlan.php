<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionPlan extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'driver_type',
        'price_sar',
        'duration_days',
        'features_json',
        'usage_limits_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_sar' => 'decimal:2',
            'duration_days' => 'integer',
            'features_json' => 'array',
            'usage_limits_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(DriverSubscription::class, 'plan_id');
    }
}
