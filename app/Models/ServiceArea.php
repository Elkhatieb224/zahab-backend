<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceArea extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name_ar',
        'name_en',
        'polygon_json',
        'center_lat',
        'center_lng',
        'enabled_services_json',
        'operational_rules_json',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'polygon_json' => 'array',
            'enabled_services_json' => 'array',
            'operational_rules_json' => 'array',
            'center_lat' => 'decimal:7',
            'center_lng' => 'decimal:7',
            'is_active' => 'boolean',
        ];
    }

    public function pricingRules(): HasMany
    {
        return $this->hasMany(PricingRule::class);
    }

    public function captains(): HasMany
    {
        return $this->hasMany(Captain::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
