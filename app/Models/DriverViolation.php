<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriverViolation extends Model
{
    protected $fillable = [
        'captain_user_id',
        'order_id',
        'violation_type',
        'severity',
        'description',
        'action_taken',
        'deduction_id',
        'recorded_by_admin_id',
    ];

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'recorded_by_admin_id');
    }
}
