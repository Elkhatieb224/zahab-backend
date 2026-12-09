<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rating extends Model
{
    protected $fillable = [
        'order_id',
        'direction',
        'stars',
        'comment',
        'reason',
        'hidden_at',
        'is_flagged',
        'appeal_status',
        'appeal_note',
        'moderated_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'hidden_at' => 'datetime',
            'is_flagged' => 'boolean',
            'stars' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'moderated_by_admin_id');
    }
}
