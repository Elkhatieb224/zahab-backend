<?php

namespace App\Services\Pricing;

use App\Models\Order;
use App\Models\Setting;

/**
 * VAT is charged on the delivery fee. Purchases stay a pass-through amount.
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

        $delivery = (float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0));
        $tax = $this->onDelivery($delivery);
        if (round((float) ($order->tax_sar ?? 0), 2) === $tax) {
            return $order;
        }

        $order->forceFill(['tax_sar' => $tax])->save();

        return $order;
    }

    private function alreadyPaid(Order $order): bool
    {
        return in_array($order->payment_status, ['captured', 'refunded', 'partially_refunded'], true)
            || (float) ($order->total_paid_sar ?? 0) > 0;
    }
}
