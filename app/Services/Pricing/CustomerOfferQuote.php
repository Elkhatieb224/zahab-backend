<?php

namespace App\Services\Pricing;

use App\Models\Order;

/**
 * Customer-facing offer total: captain delivery bid plus tax and operating fees.
 */
class CustomerOfferQuote
{
    public function __construct(
        private readonly ExtraPlaceFee $extraPlaces,
        private readonly TaxService $tax,
        private readonly PricingService $pricing,
    ) {}

    /**
     * @return array{delivery_fee_sar: float, extra_places_fee_sar: float, operational_fee_sar: float, tax_sar: float, total_sar: float}
     */
    public function forBid(Order $order, float $deliveryFee): array
    {
        $delivery = round(max(0, $deliveryFee), 2);
        $extra = $this->extraPlaces->forOrder($order);
        $operational = $this->operationalFee($order);
        $tax = $this->tax->onDelivery($delivery + $extra);

        return [
            'delivery_fee_sar' => $delivery,
            'extra_places_fee_sar' => $extra,
            'operational_fee_sar' => $operational,
            'tax_sar' => $tax,
            'total_sar' => round($delivery + $extra + $operational + $tax, 2),
        ];
    }

    public function operationalFee(Order $order): float
    {
        $snapshot = is_array($order->pricing_snapshot_json) ? $order->pricing_snapshot_json : [];
        if (! isset($snapshot['service_fee_sar']) && ! isset($snapshot['peak_hour_fee_sar'])) {
            $rule = $this->pricing->resolveRuleForOrder($order, $order->created_at);
            $snapshot = $this->pricing->snapshot($rule) ?? [];
        }
        $service = (float) ($snapshot['service_fee_sar'] ?? 0);
        $special = 0.0;
        $peakHours = $snapshot['peak_hours_json'] ?? null;
        $peak = $this->pricing->isPeakAt(
            is_array($peakHours) ? $peakHours : null,
            $order->created_at ?? now(),
        ) ? (float) ($snapshot['peak_hour_fee_sar'] ?? 0) : 0.0;

        return round(max(0, $service + $special + $peak), 2);
    }
}
