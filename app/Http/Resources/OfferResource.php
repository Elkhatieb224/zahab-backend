<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Offer */
class OfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'price_sar' => number_format((float) $this->price_sar, 2, '.', ''),
            'currency' => 'SAR',
            'eta_minutes' => $this->eta_minutes,
            'distance_km' => $this->distance_km !== null ? number_format((float) $this->distance_km, 2, '.', '') : null,
            'rating' => $this->rating_snapshot,
            'trips_count' => $this->trips_count_snapshot,
            'courier_name' => self::publicCourierName($this->courier_name_snapshot),
            'is_lowest_price' => (bool) $this->is_lowest_price,
            'status' => $this->status,
            'created_at' => optional($this->created_at)?->toIso8601String(),
        ];
    }

    public static function publicCourierName(?string $name): string
    {
        $clean = trim((string) $name);
        $stripped = trim((string) preg_replace('/\s*[\(（][^)）]*(مستقل|زهاب|شركة|تابع)[^)）]*[\)）]/u', '', $clean));

        return $stripped !== '' ? $stripped : $clean;
    }
}
