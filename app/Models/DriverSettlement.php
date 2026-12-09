<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class DriverSettlement extends Model
{
    protected $fillable = [
        'settlement_number',
        'captain_user_id',
        'driver_type',
        'period_start',
        'period_end',
        'gross_earnings_sar',
        'commission_sar',
        'rewards_sar',
        'deductions_sar',
        'net_payable_sar',
        'status',
        'notes',
        'created_by_admin_id',
        'approved_by_admin_id',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'gross_earnings_sar' => 'decimal:2',
            'commission_sar' => 'decimal:2',
            'rewards_sar' => 'decimal:2',
            'deductions_sar' => 'decimal:2',
            'net_payable_sar' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverSettlement $settlement): void {
            if (empty($settlement->settlement_number)) {
                $settlement->settlement_number = 'STL-'.strtoupper(Str::random(10));
            }
        });
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(DriverSettlementOrder::class, 'settlement_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(DriverPayout::class, 'settlement_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by_admin_id');
    }
}
