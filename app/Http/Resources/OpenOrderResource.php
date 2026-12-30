<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order a captain may bid on: what is needed to price the trip, with nothing about
 * the customer or the other offers.
 *
 * @mixin \App\Models\Order
 */
class OpenOrderResource extends JsonResource
{
    /** Details customers fill in the order forms. Anything else in the payload stays hidden. */
    private const PAYLOAD_KEYS = [
        'description', 'categories', 'notes', 'places', 'items', 'lines', 'tab', 'quantity', 'large_cylinder', 'water', 'from', 'to', 'preferred_store', 'refill_own',
    ];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'service_type' => $this->service_type,
            'status' => $this->status,
            'title' => $this->title,
            'currency' => 'SAR',
            'payload' => array_intersect_key($this->payload ?? [], array_flip(self::PAYLOAD_KEYS)),
            'pickup_address' => $this->pickup_address,
            'pickup_lat' => $this->pickup_lat !== null ? (float) $this->pickup_lat : null,
            'pickup_lng' => $this->pickup_lng !== null ? (float) $this->pickup_lng : null,
            'delivery_address' => $this->delivery_address,
            'delivery_lat' => $this->delivery_lat !== null ? (float) $this->delivery_lat : null,
            'delivery_lng' => $this->delivery_lng !== null ? (float) $this->delivery_lng : null,
            'distance_km' => $this->bid_distance_km,
            'trip_distance_km' => $this->trip_distance_km,
            'suggested_price_sar' => $this->suggested_price_sar,
            'extra_places_fee_sar' => number_format(app(\App\Services\Pricing\ExtraPlaceFee::class)->forOrder($this->resource), 2, '.', ''),
            'commission_type' => $this->commission_type,
            'commission_value' => $this->commission_value,
            'offers_until' => $this->bid_expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
