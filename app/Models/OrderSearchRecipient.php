<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A captain the order reached in one attempt. The unique (attempt, captain) pair stops repeats.
 */
class OrderSearchRecipient extends Model
{
    protected $guarded = ['id'];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(OrderSearchAttempt::class, 'attempt_id');
    }

    public function captainProfile(): BelongsTo
    {
        return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id');
    }
}
