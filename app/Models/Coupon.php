<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Coupon extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name_ar',
        'discount_type',
        'discount_value',
        'max_discount_sar',
        'min_order_sar',
        'service_type',
        'starts_at',
        'ends_at',
        'max_uses',
        'max_uses_per_customer',
        'used_count',
        'service_area_id',
        'target_user_ids_json',
        'campaign_name',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'max_discount_sar' => 'decimal:2',
            'min_order_sar' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'target_user_ids_json' => 'array',
            'active' => 'boolean',
        ];
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(CouponUsage::class);
    }
}
