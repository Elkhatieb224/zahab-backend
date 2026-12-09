<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverSettlementOrder extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'settlement_id',
        'order_id',
        'driver_net_sar',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'driver_net_sar' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(DriverSettlement::class, 'settlement_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
