<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One search for captains. Sending the order again starts a new attempt and keeps the old one.
 */
class OrderSearchAttempt extends Model
{
    public const SEARCHING = 'searching';

    public const ACCEPTED = 'accepted';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const NO_DRIVERS = 'no_drivers';

    public const NO_OFFERS = 'no_offers';

    public const OFFERS_EXPIRED = 'offers_expired';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'center_lat' => 'float',
            'center_lng' => 'float',
            'expansion_enabled' => 'boolean',
            'started_at' => 'datetime',
            'next_stage_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(OrderSearchRecipient::class, 'attempt_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class, 'search_attempt_id');
    }

    /**
     * The last second belongs to the end, as in the queries that look for ended searches.
     */
    public function hasEnded(): bool
    {
        return ! $this->expires_at->isFuture();
    }

    public function isSearching(): bool
    {
        return $this->status === self::SEARCHING;
    }

    public function hasCenter(): bool
    {
        return $this->center_lat !== null && $this->center_lng !== null;
    }
}
