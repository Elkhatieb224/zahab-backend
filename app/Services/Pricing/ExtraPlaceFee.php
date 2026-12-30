<?php

namespace App\Services\Pricing;

use App\Models\Order;

/**
 * Each store place after the first adds a fixed fee. Purchases stay separate.
 */
class ExtraPlaceFee
{
    public const SAR_PER_EXTRA_PLACE = 5.0;

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function forPayload(?array $payload): float
    {
        $count = $this->placeCount($payload);

        return round(max(0, $count - 1) * self::SAR_PER_EXTRA_PLACE, 2);
    }

    public function forOrder(Order $order): float
    {
        $stored = (float) ($order->extra_places_fee_sar ?? 0);
        if ($stored > 0) {
            return round($stored, 2);
        }

        if ($order->service_type !== 'storeOrder') {
            return 0.0;
        }

        return $this->forPayload(is_array($order->payload) ? $order->payload : null);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function placeCount(?array $payload): int
    {
        if (! is_array($payload)) {
            return 0;
        }

        $places = $payload['places'] ?? null;
        if (is_array($places) && $places !== []) {
            return count($places);
        }

        $categories = $payload['categories'] ?? null;
        if (is_array($categories)) {
            return count(array_unique(array_map('strval', $categories)));
        }

        return 0;
    }
}
