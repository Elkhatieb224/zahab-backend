<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverShift extends Model
{
    protected $fillable = [
        'captain_user_id',
        'service_area_id',
        'shift_date',
        'started_at',
        'ended_at',
        'hours_worked',
        'status',
        'notes',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'hours_worked' => 'decimal:2',
        ];
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function serviceArea(): BelongsTo
    {
        return $this->belongsTo(ServiceArea::class);
    }
}
