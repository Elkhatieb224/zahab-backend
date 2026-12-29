<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Push choices per user. The in-app inbox is not affected by them.
 */
class NotificationPreference extends Model
{
    /** Keys used by the app, with the value for users who never changed them. */
    public const DEFAULTS = ['offers' => true, 'orderStatus' => true, 'promotions' => true];

    private const KEY_BY_CATEGORY = [
        'offers' => 'offers',
        'orders' => 'orderStatus',
        'campaign' => 'promotions',
        'promotions' => 'promotions',
    ];

    protected $fillable = ['user_id', 'pref_key', 'enabled'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, bool>
     */
    public static function valuesFor(int $userId): array
    {
        $saved = self::query()->where('user_id', $userId)->get()->pluck('enabled', 'pref_key')->all();

        return array_merge(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    public static function allowsPush(int $userId, ?string $category): bool
    {
        $key = self::KEY_BY_CATEGORY[$category] ?? null;

        return $key === null || self::valuesFor($userId)[$key];
    }
}
