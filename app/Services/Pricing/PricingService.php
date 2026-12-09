<?php

namespace App\Services\Pricing;

use App\Models\Captain;
use App\Models\DriverSubscription;
use App\Models\PricingRule;
use App\Models\PricingRuleHistory;
use App\Services\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PricingService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Resolve the most specific active pricing rule for an area + service type at a point in time.
     */
    public function resolveRule(?int $serviceAreaId, ?string $serviceType, ?Carbon $at = null): ?PricingRule
    {
        $now = $at ?? now();

        $candidates = PricingRule::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $now))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $now))
            ->where(function ($q) use ($serviceAreaId) {
                $q->whereNull('service_area_id');
                if ($serviceAreaId !== null) {
                    $q->orWhere('service_area_id', $serviceAreaId);
                }
            })
            ->where(function ($q) use ($serviceType) {
                $q->whereNull('service_type');
                if ($serviceType !== null) {
                    $q->orWhere('service_type', $serviceType);
                }
            })
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        // Highest specificity wins: (area + service) > (area only) > (service only) > global
        return $candidates->sortByDesc(function (PricingRule $rule) use ($serviceAreaId, $serviceType): int {
            $score = 0;
            if ($serviceAreaId !== null && (int) $rule->service_area_id === $serviceAreaId) {
                $score += 2;
            }
            if ($serviceType !== null && $rule->service_type === $serviceType) {
                $score += 1;
            }

            return $score;
        })->first();
    }

    /**
     * Estimate delivery fee from a pricing rule + distance.
     */
    public function estimateDeliveryFee(?PricingRule $rule, float $distanceKm = 0, bool $isSpecial = false, bool $isPeak = false): float
    {
        if (! $rule) {
            return 0.0;
        }

        $base = max((float) $rule->min_delivery_fee_sar, $distanceKm * (float) $rule->price_per_km_sar);
        $fee = $base + (float) $rule->service_fee_sar;

        if ($isSpecial) {
            $fee += (float) $rule->special_order_fee_sar;
        }
        if ($isPeak) {
            $fee += (float) $rule->peak_hour_fee_sar;
        }

        return round($fee, 2);
    }

    /**
     * Compute platform commission for an INDEPENDENT driver ONLY.
     * NEVER applies to company drivers.
     */
    public function calculateIndependentCommission(Captain $captain, float $deliveryFeeSar, ?PricingRule $rule = null, ?array $pricingSnapshot = null): float
    {
        if ($captain->isCompanyDriver()) {
            return 0.0;
        }

        if ($deliveryFeeSar <= 0) {
            return 0.0;
        }

        // 0. Active subscription plan exempts independent driver from app delivery commission (tax only applies)
        $hasActiveSubscription = DriverSubscription::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->exists();

        if ($hasActiveSubscription) {
            return 0.0;
        }

        // 1. Captain-specific override
        if ($captain->commission_override_type && $captain->commission_override_value !== null) {
            return $this->applyCommissionFormula(
                $deliveryFeeSar,
                $captain->commission_override_type,
                (float) $captain->commission_override_value
            );
        }

        // 2. Frozen order pricing snapshot (guarantees historical orders never change when rules change!)
        if (is_array($pricingSnapshot) && isset($pricingSnapshot['platform_commission_type'], $pricingSnapshot['platform_commission_value'])) {
            return $this->applyCommissionFormula(
                $deliveryFeeSar,
                (string) $pricingSnapshot['platform_commission_type'],
                (float) $pricingSnapshot['platform_commission_value']
            );
        }

        // 3. Active pricing rule
        if ($rule && (float) $rule->platform_commission_value > 0) {
            return $this->applyCommissionFormula(
                $deliveryFeeSar,
                (string) $rule->platform_commission_type,
                (float) $rule->platform_commission_value
            );
        }

        return 0.0;
    }

    /**
     * Create a pricing rule and record its initial version snapshot.
     *
     * @param  array<string, mixed>  $data
     */
    public function createRule(array $data, int $adminId, ?string $reason = null): PricingRule
    {
        return DB::transaction(function () use ($data, $adminId, $reason) {
            $rule = PricingRule::query()->create(array_merge($data, [
                'version' => 1,
                'created_by_admin_id' => $adminId,
            ]));

            PricingRuleHistory::query()->create([
                'pricing_rule_id' => $rule->id,
                'version' => 1,
                'snapshot_json' => $rule->toArray(),
                'changed_by_admin_id' => $adminId,
                'change_reason' => $reason ?? 'Initial pricing rule creation',
                'created_at' => now(),
            ]);

            $this->audit->log(
                action: 'pricing.create',
                entityType: 'pricing_rule',
                entityId: (string) $rule->id,
                after: $rule->toArray(),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $rule;
        });
    }

    /**
     * Update a pricing rule with full versioned history.
     * Historical orders are NEVER recalculated because they hold their own immutable amounts & pricing_snapshot_json.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRule(PricingRule $rule, array $data, int $adminId, ?string $reason = null): PricingRule
    {
        return DB::transaction(function () use ($rule, $data, $adminId, $reason) {
            $before = $rule->toArray();
            $nextVersion = ((int) $rule->version) + 1;

            $rule->fill(array_merge($data, ['version' => $nextVersion]))->save();

            PricingRuleHistory::query()->create([
                'pricing_rule_id' => $rule->id,
                'version' => $nextVersion,
                'snapshot_json' => $rule->toArray(),
                'changed_by_admin_id' => $adminId,
                'change_reason' => $reason ?? 'Pricing rule updated',
                'created_at' => now(),
            ]);

            $this->audit->log(
                action: 'pricing.update',
                entityType: 'pricing_rule',
                entityId: (string) $rule->id,
                before: $before,
                after: $rule->toArray(),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $rule->refresh();
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function snapshot(?PricingRule $rule): ?array
    {
        if (! $rule) {
            return null;
        }

        return [
            'pricing_rule_id' => $rule->id,
            'version' => $rule->version,
            'price_per_km_sar' => (string) $rule->price_per_km_sar,
            'min_delivery_fee_sar' => (string) $rule->min_delivery_fee_sar,
            'service_fee_sar' => (string) $rule->service_fee_sar,
            'platform_commission_type' => $rule->platform_commission_type,
            'platform_commission_value' => (string) $rule->platform_commission_value,
            'special_order_fee_sar' => (string) $rule->special_order_fee_sar,
            'peak_hour_fee_sar' => (string) $rule->peak_hour_fee_sar,
            'captured_at' => now()->toIso8601String(),
        ];
    }

    private function applyCommissionFormula(float $deliveryFee, string $type, float $value): float
    {
        if ($value <= 0) {
            return 0.0;
        }

        $commission = $type === 'fixed'
            ? $value
            : ($deliveryFee * ($value / 100));

        return round(min($deliveryFee, max(0, $commission)), 2);
    }
}
