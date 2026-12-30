<?php

namespace App\Services\Earnings;

use App\Models\Assignment;
use App\Models\Captain;
use App\Models\EarningEntry;
use App\Models\Order;
use App\Services\Finance\LedgerService;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\DB;

class EarningService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PricingService $pricing,
    ) {}

    /**
     * Accrue per-order delivery earning ONLY for Independent Drivers.
     *
     * CRITICAL BUSINESS RULE:
     * Company drivers (`driver_type === 'company'`) DO NOT automatically earn per-order fees.
     * Their compensation is strictly governed by their approved contract/compensation plan
     * (monthly salary, per shift, per hour, custom contract, or manual approved settlement).
     *
     * CRITICAL ACCOUNTING RULE:
     * `purchases_amount_sar` is NEVER included in driver net earnings or platform revenue.
     */
    public function accrueOnDelivery(Order $order): ?EarningEntry
    {
        $assignment = Assignment::query()->where('order_id', $order->id)->first();
        if (! $assignment) {
            return null;
        }

        $captain = Captain::query()->find($assignment->captain_user_id);

        // STRICT SEPARATION: Company drivers never auto-accrue per-order earnings!
        if ($captain && $captain->isCompanyDriver()) {
            $deliveryFee = (float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0));
            if ($deliveryFee > 0) {
                $this->ledger->post([
                    'idempotency_key' => "order:{$order->id}:company_delivery_fee",
                    'category' => 'delivery_fee',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => $deliveryFee,
                    'order_id' => $order->id,
                    'captain_user_id' => $captain->user_id,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'description' => 'رسوم توصيل طلب (سائق تابع للشركة — لا أجر تلقائي لكل طلب) #'.$order->public_id,
                ]);
            }

            return null;
        }

        $existing = EarningEntry::query()
            ->where('order_id', $order->id)
            ->where('kind', 'fare')
            ->first();

        if ($existing) {
            return $existing;
        }

        // Delivery fee and extra-place fee. Purchases stay a pass-through.
        $delivery = (float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0));
        $extraPlaces = app(\App\Services\Pricing\ExtraPlaceFee::class)->forOrder($order);
        $gross = round($delivery + $extraPlaces, 2);

        $rule = $this->pricing->resolveRule($order->service_area_id, $order->service_type, $order->created_at);
        $commission = $captain
            ? $this->pricing->calculateIndependentCommission($captain, $delivery, $rule, $order->pricing_snapshot_json)
            : 0.0;

        $net = round(max(0, $gross - $commission), 2);

        return DB::transaction(function () use ($order, $assignment, $delivery, $gross, $commission, $net) {
            $order->update([
                'delivery_fee_sar' => $delivery,
                'platform_commission_sar' => $commission,
            ]);

            $entry = EarningEntry::query()->create([
                'captain_user_id' => $assignment->captain_user_id,
                'order_id' => $order->id,
                'assignment_id' => $assignment->id,
                'kind' => 'fare',
                'gross_sar' => $gross,
                'commission_sar' => $commission,
                'net_sar' => $net,
                'status' => 'available',
                'available_at' => now(),
            ]);

            if ($gross > 0) {
                $this->ledger->post([
                    'idempotency_key' => "order:{$order->id}:delivery_fee",
                    'category' => 'delivery_fee',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => $gross,
                    'order_id' => $order->id,
                    'captain_user_id' => $assignment->captain_user_id,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'description' => 'رسوم توصيل طلب #'.$order->public_id,
                ]);
            }

            if ($commission > 0) {
                $this->ledger->post([
                    'idempotency_key' => "order:{$order->id}:platform_commission",
                    'category' => 'platform_commission',
                    'account_scope' => 'platform',
                    'direction' => 'credit',
                    'amount_sar' => $commission,
                    'order_id' => $order->id,
                    'captain_user_id' => $assignment->captain_user_id,
                    'reference_type' => 'order',
                    'reference_id' => $order->id,
                    'description' => 'عمولة المنصة (سائق مستقل) #'.$order->public_id,
                ]);
            }

            if ($net > 0) {
                $this->ledger->post([
                    'idempotency_key' => "order:{$order->id}:independent_driver_earning",
                    'category' => 'independent_driver_earning',
                    'account_scope' => 'driver_independent',
                    'direction' => 'credit',
                    'amount_sar' => $net,
                    'order_id' => $order->id,
                    'captain_user_id' => $assignment->captain_user_id,
                    'reference_type' => 'earning_entry',
                    'reference_id' => $entry->id,
                    'description' => 'مستحق سائق مستقل لطلب #'.$order->public_id,
                ]);
            }

            return $entry;
        });
    }
}
