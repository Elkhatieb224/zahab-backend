<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverCompensationPlan extends Model
{
    protected $fillable = [
        'captain_user_id',
        'contract_id',
        'plan_type',
        'base_amount_sar',
        'shift_rate_sar',
        'hourly_rate_sar',
        'commission_type',
        'commission_value',
        'currency',
        'effective_from',
        'effective_to',
        'status',
        'approved_by_admin_id',
        'approved_at',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'base_amount_sar' => 'decimal:2',
            'shift_rate_sar' => 'decimal:2',
            'hourly_rate_sar' => 'decimal:2',
            'commission_value' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'approved_at' => 'datetime',
            'config_json' => 'array',
        ];
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(DriverContract::class, 'contract_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by_admin_id');
    }
}
