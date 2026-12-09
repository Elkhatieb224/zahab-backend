<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DriverPayout extends Model
{
    protected $fillable = [
        'payout_number',
        'settlement_id',
        'withdrawal_id',
        'captain_user_id',
        'driver_type',
        'amount_sar',
        'status',
        'transfer_reference',
        'paid_at',
        'proof_path',
        'approved_by_admin_id',
        'paid_by_admin_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_sar' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DriverPayout $payout): void {
            if (empty($payout->payout_number)) {
                $payout->payout_number = 'PAY-'.strtoupper(Str::random(10));
            }
        });
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverSettlement::class, 'settlement_id');
    }

    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(Withdrawal::class);
    }
}
