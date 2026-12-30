<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The full order, for the admin API. Customers and captains get the narrower resources.
 *
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $assignment = $this->relationLoaded('assignment') ? $this->currentAssignment() : null;
        $profile = $assignment?->relationLoaded('captainProfile')
            ? $assignment->captainProfile
            : $assignment?->captainProfile;
        $location = $this->relationLoaded('latestLocation') ? $this->latestLocation : null;
        $customerProfile = $this->relationLoaded('customerProfile') ? $this->customerProfile : null;
        $invoice = $this->relationLoaded('invoice') ? $this->invoice : null;

        return [
            'id' => $this->public_id,
            'service_type' => $this->service_type,
            'status' => $this->status,
            'title' => $this->title,
            'price_sar' => $this->price_sar !== null ? number_format((float) $this->price_sar, 2, '.', '') : null,
            'delivery_fee_sar' => $this->delivery_fee_sar !== null ? number_format((float) $this->delivery_fee_sar, 2, '.', '') : null,
            'extra_places_fee_sar' => number_format(app(\App\Services\Pricing\ExtraPlaceFee::class)->forOrder($this->resource), 2, '.', ''),
            'operational_fee_sar' => number_format(app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($this->resource), 2, '.', ''),
            'trip_distance_km' => app(\App\Services\Pricing\PricingService::class)->quoteOrder($this->resource)['trip_distance_km'],
            'suggested_price_sar' => app(\App\Services\Pricing\PricingService::class)->quoteOrder($this->resource)['suggested_price_sar'],
            'purchases_amount_sar' => $this->purchases_amount_sar !== null ? number_format((float) $this->purchases_amount_sar, 2, '.', '') : null,
            'discount_sar' => $this->discount_sar !== null ? number_format((float) $this->discount_sar, 2, '.', '') : null,
            'tax_sar' => $this->tax_sar !== null ? number_format((float) $this->tax_sar, 2, '.', '') : null,
            'total_paid_sar' => $this->total_paid_sar !== null ? number_format((float) $this->total_paid_sar, 2, '.', '') : null,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'invoice_status' => $invoice?->status,
            'currency' => 'SAR',
            'offers_count' => $this->offers_count,
            'payload' => $this->payload,
            'coupon_code' => $this->coupon_code,
            'pickup_address' => $this->pickup_address,
            'pickup_lat' => $this->pickup_lat !== null ? (float) $this->pickup_lat : null,
            'pickup_lng' => $this->pickup_lng !== null ? (float) $this->pickup_lng : null,
            'delivery_address' => $this->delivery_address,
            'delivery_lat' => $this->delivery_lat !== null ? (float) $this->delivery_lat : null,
            'delivery_lng' => $this->delivery_lng !== null ? (float) $this->delivery_lng : null,
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'status_changed_at' => optional($this->status_changed_at)?->toIso8601String(),
            'accepted_at' => optional($this->accepted_at)?->toIso8601String(),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
            'customer' => $customerProfile ? [
                'name' => $customerProfile->full_name,
                'phone' => $customerProfile->relationLoaded('user')
                    ? $customerProfile->user?->phone
                    : null,
            ] : null,
            'assignment_status' => $assignment?->status,
            'captain' => $assignment ? [
                'name' => $profile?->full_name,
                'rating' => $profile?->rating_avg !== null ? (float) $profile->rating_avg : null,
                'trips_count' => $profile?->trips_count,
                'vehicle_class' => $profile?->vehicle_class,
            ] : null,
            'latest_location' => $location ? [
                'lat' => (float) $location->lat,
                'lng' => (float) $location->lng,
                'heading' => $location->heading !== null ? (float) $location->heading : null,
                'recorded_at' => optional($location->recorded_at)?->toIso8601String(),
            ] : null,
        ];
    }
}
