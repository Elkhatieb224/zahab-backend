<?php

namespace App\Http\Resources;

use App\Services\Pricing\CustomerOfferQuote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Offer */
class OfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $bid = (float) $this->price_sar;
        $order = $this->relationLoaded('order') ? $this->order : $this->order()->first();
        $quote = $order
            ? app(CustomerOfferQuote::class)->forBid($order, $bid)
            : [
                'delivery_fee_sar' => $bid,
                'extra_places_fee_sar' => 0.0,
                'operational_fee_sar' => 0.0,
                'tax_sar' => 0.0,
                'total_sar' => $bid,
            ];
        $forCustomer = $request->user()?->actor_type === 'customer';
        $shown = $forCustomer ? $quote['total_sar'] : $bid;

        return [
            'id' => $this->id,
            'price_sar' => number_format($shown, 2, '.', ''),
            'delivery_fee_sar' => number_format($quote['delivery_fee_sar'], 2, '.', ''),
            'extra_places_fee_sar' => number_format($quote['extra_places_fee_sar'], 2, '.', ''),
            'operational_fee_sar' => number_format($quote['operational_fee_sar'], 2, '.', ''),
            'tax_sar' => number_format($quote['tax_sar'], 2, '.', ''),
            'customer_price_sar' => number_format($quote['total_sar'], 2, '.', ''),
            'price_includes_costs' => $forCustomer,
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
