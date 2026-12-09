<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RewardRule extends Model
{
    protected $fillable = [
        'name_ar',
        'name_en',
        'target_driver_type',
        'trigger_type',
        'conditions_json',
        'reward_amount_sar',
        'requires_approval',
        'is_active',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'conditions_json' => 'array',
            'reward_amount_sar' => 'decimal:2',
            'requires_approval' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }
}
