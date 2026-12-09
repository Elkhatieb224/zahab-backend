<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

/**
 * Immutable central financial ledger entry.
 * Updates and hard deletes are prohibited; corrections must be posted as reversal entries.
 */
class FinancialTransaction extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'reference_code',
        'idempotency_key',
        'category',
        'account_scope',
        'direction',
        'amount_sar',
        'currency',
        'order_id',
        'user_id',
        'captain_user_id',
        'reference_type',
        'reference_id',
        'reversed_transaction_id',
        'description',
        'meta_json',
        'created_by_admin_id',
        'posted_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_sar' => 'decimal:2',
            'meta_json' => 'array',
            'posted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FinancialTransaction $tx): void {
            if (empty($tx->reference_code)) {
                $tx->reference_code = 'FTX-'.strtoupper(Str::random(12));
            }
            if (empty($tx->posted_at)) {
                $tx->posted_at = now();
            }
            if (empty($tx->created_at)) {
                $tx->created_at = now();
            }
        });

        static::updating(function (): void {
            throw new LogicException('Financial ledger entries are immutable; post a reversal entry instead.');
        });

        static::deleting(function (): void {
            throw new LogicException('Financial ledger entries cannot be deleted; post a reversal entry instead.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_transaction_id');
    }
}
