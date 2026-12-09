<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DriverContract extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'captain_user_id',
        'contract_number',
        'driver_type',
        'start_date',
        'end_date',
        'status',
        'terms_json',
        'notes',
        'approved_by_admin_id',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'terms_json' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function captain(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by_admin_id');
    }

    public function compensationPlans(): HasMany
    {
        return $this->hasMany(DriverCompensationPlan::class, 'contract_id');
    }
}
