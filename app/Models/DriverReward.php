<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DriverReward extends Model
{
    protected $fillable = [
        'reference_code',
        'idempotency_key',
        'captain_user_id',
        'driver_type_snapshot',
        'category',
        'calc_type',
        'amount_sar',
        'percentage',
        'reason',
        'due_date',
        'attachment_path',
        'approval_status',
        'posting_status',
        'reward_rule_id',
        'financial_transaction_id',
        'created_by_admin_id',
        'approved_by_admin_id',
        'approved_at',
        'reversed_by_admin_id',
        'reversal_reason',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_sar' => 'decimal:2',
            'percentage' => 'decimal:2',
            'due_date' => 'date',
            'approved_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverReward $reward): void {
            if (empty($reward->reference_code)) {
                $reward->reference_code = 'RWD-'.strtoupper(Str::random(10));
            }
        });
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(RewardRule::class, 'reward_rule_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by_admin_id');
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class, 'financial_transaction_id');
    }
}
