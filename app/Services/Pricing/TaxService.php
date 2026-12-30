<?php

namespace App\Services\Pricing;

use App\Models\Order;
use App\Models\Setting;

/**
 * VAT is charged on delivery fees, including extra-place fees. Purchases stay untaxed.
 */
class TaxService
{
    public function enabled(): bool
    {
        return filter_var(Setting::getValue('tax.enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public function ratePercent(): float
    {
        return max(0, (float) Setting::getValue('tax.rate_percent', 15));
    }

    public function onDelivery(float $deliveryFeeSar): float
    {
        if (! $this->enabled() || $deliveryFeeSar <= 0) {
            return 0.0;
        }

        return round($deliveryFeeSar * $this->ratePercent() / 100, 2);
    }

    /**
     * Store the current VAT on an unpaid order. Captured payments keep the tax already charged.
     */
    public function sync(Order $order): Order
    {
        if ($this->alreadyPaid($order)) {
            return $order;
        }

        $tax = $this->onDelivery($this->taxableDeliveryAmount($order));
        if (round((float) ($order->tax_sar ?? 0), 2) === $tax) {
            return $order;
        }

        $order->forceFill(['tax_sar' => $tax])->save();

        return $order;
    }

    public function taxableDeliveryAmount(Order $order): float
    {
        $delivery = (float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0));
        $extraPlaces = app(ExtraPlaceFee::class)->forOrder($order);

        return round(max(0, $delivery + $extraPlaces), 2);
    }

    private function alreadyPaid(Order $order): bool
    {
        return in_array($order->payment_status, ['captured', 'refunded', 'partially_refunded'], true)
            || (float) ($order->total_paid_sar ?? 0) > 0;
    }
}
