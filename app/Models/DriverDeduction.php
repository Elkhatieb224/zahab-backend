<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DriverDeduction extends Model
{
    protected $fillable = [
        'reference_code',
        'idempotency_key',
        'captain_user_id',
        'order_id',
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
        static::creating(function (DriverDeduction $deduction): void {
            if (empty($deduction->reference_code)) {
                $deduction->reference_code = 'DED-'.strtoupper(Str::random(10));
            }
        });
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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
