<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * What Firebase already has for an order, and whether something newer is waiting.
 */
class OrderRealtimeState extends Model
{
    protected $primaryKey = 'order_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['published_json' => 'array'];
    }

    /**
     * Saved in the same transaction as the change itself, so the update cannot be lost.
     */
    public static function markChanged(int $orderId): void
    {
        self::query()->insertOrIgnore(['order_id' => $orderId, 'version' => 0, 'created_at' => now(), 'updated_at' => now()]);
        self::query()->whereKey($orderId)->update(['version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }
}
