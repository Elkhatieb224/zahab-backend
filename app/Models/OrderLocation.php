<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderLocation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'captain_user_id',
        'is_current',
        'lat',
        'lng',
        'heading',
        'speed_kmh',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'heading' => 'decimal:2',
            'speed_kmh' => 'decimal:2',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }
}
