<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderReceipt extends Model
{
    protected $fillable = [
        'order_id',
        'receipt_type',
        'amount_sar',
        'storage_key',
        'reference_number',
        'verified_status',
        'verified_by_admin_id',
        'verified_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_sar' => 'decimal:2',
            'verified_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'verified_by_admin_id');
    }
}
