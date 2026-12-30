<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PricingRule extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name_ar',
        'name_en',
        'service_area_id',
        'service_type',
        'price_per_km_sar',
        'min_delivery_fee_sar',
        'service_fee_sar',
        'platform_commission_type',
        'platform_commission_value',
        'special_order_fee_sar',
        'peak_hour_fee_sar',
        'peak_hours_json',
        'min_order_value_sar',
        'max_order_value_sar',
        'discount_rules_json',
        'effective_from',
        'effective_to',
        'is_active',
        'suggested_pricing_enabled',
        'version',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'price_per_km_sar' => 'decimal:2',
            'min_delivery_fee_sar' => 'decimal:2',
            'service_fee_sar' => 'decimal:2',
            'platform_commission_value' => 'decimal:2',
            'special_order_fee_sar' => 'decimal:2',
            'peak_hour_fee_sar' => 'decimal:2',
            'min_order_value_sar' => 'decimal:2',
            'max_order_value_sar' => 'decimal:2',
            'peak_hours_json' => 'array',
            'discount_rules_json' => 'array',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
            'is_active' => 'boolean',
            'suggested_pricing_enabled' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(PricingRuleHistory::class)->latest('version');
    }
}
