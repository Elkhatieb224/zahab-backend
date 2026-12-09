<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'service_type' => $this->service_type,
            'status' => $this->status,
            'title' => $this->title,
            'price_sar' => $this->price_sar !== null ? number_format((float) $this->price_sar, 2, '.', '') : null,
            'currency' => 'SAR',
            'offers_count' => $this->offers_count,
            'payload' => $this->payload,
            'coupon_code' => $this->coupon_code,
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'status_changed_at' => optional($this->status_changed_at)?->toIso8601String(),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
        ];
    }
}
