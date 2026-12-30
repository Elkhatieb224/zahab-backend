<?php

namespace App\Services\Pricing;

use App\Models\Captain;
use App\Models\DriverSubscription;
use App\Models\Order;
use App\Models\PricingRule;
use App\Models\PricingRuleHistory;
use App\Services\Audit\AuditLogger;
use App\Support\Geo;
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
        if ($deliveryFeeSar <= 0) {
            return 0.0;
        }

        $formula = $this->effectiveCommission($captain, $rule, $pricingSnapshot);

        return $this->applyCommissionFormula($deliveryFeeSar, $formula['type'], $formula['value']);
    }

    /**
     * The commission formula this captain is charged on this order, after exemptions.
     * Company drivers and an active subscription pay no delivery commission.
     *
     * @return array{type: string, value: float}
     */
    public function effectiveCommission(Captain $captain, ?PricingRule $rule = null, ?array $pricingSnapshot = null): array
    {
        if ($captain->isCompanyDriver() || $this->hasActiveSubscription($captain)) {
            return ['type' => 'percent', 'value' => 0.0];
        }

        if ($captain->commission_override_type && $captain->commission_override_value !== null) {
            return [
                'type' => (string) $captain->commission_override_type,
                'value' => (float) $captain->commission_override_value,
            ];
        }

        if (is_array($pricingSnapshot) && isset($pricingSnapshot['platform_commission_type'], $pricingSnapshot['platform_commission_value'])) {
            return [
                'type' => (string) $pricingSnapshot['platform_commission_type'],
                'value' => (float) $pricingSnapshot['platform_commission_value'],
            ];
        }

        if ($rule && (float) $rule->platform_commission_value > 0) {
            return [
                'type' => (string) $rule->platform_commission_type,
                'value' => (float) $rule->platform_commission_value,
            ];
        }

        return ['type' => 'percent', 'value' => 0.0];
    }

    /**
     * Suggested bid for an open order: the frozen pricing policy applied to the trip
     * distance, never the captain's distance to the pickup.
     *
     * @return array{trip_distance_km: float|null, suggested_price_sar: string|null, commission_type: string, commission_value: string}
     */
    public function suggestedOffer(Order $order, Captain $captain): array
    {
        $snapshot = is_array($order->pricing_snapshot_json) ? $order->pricing_snapshot_json : null;
        $rule = null;
        if ($snapshot === null || $snapshot === []) {
            $rule = $this->resolveRule($order->service_area_id, $order->service_type, $order->created_at);
            $snapshot = $this->snapshot($rule);
        } elseif (isset($snapshot['pricing_rule_id'])) {
            $rule = PricingRule::query()->find($snapshot['pricing_rule_id']);
            if ($rule && (int) $rule->version !== (int) ($snapshot['version'] ?? 0)) {
                $rule = null;
            }
        }

        $tripKm = $this->tripDistanceKm($order);
        $peakHours = $snapshot['peak_hours_json'] ?? $rule?->peak_hours_json;
        $isPeak = $this->isPeakAt(is_array($peakHours) ? $peakHours : null, $order->created_at ?? now());
        $price = $this->estimateFromSnapshot($snapshot, $tripKm ?? 0.0, false, $isPeak);
        $commission = $this->effectiveCommission($captain, $rule, $snapshot);

        return [
            'trip_distance_km' => $tripKm,
            'suggested_price_sar' => $price > 0 ? number_format($price, 2, '.', '') : null,
            'commission_type' => $commission['type'],
            'commission_value' => number_format($commission['value'], 2, '.', ''),
        ];
    }

    public function tripDistanceKm(Order $order): ?float
    {
        $points = $this->routePoints($order);
        if (count($points) < 2) {
            return null;
        }

        $km = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $km += Geo::distanceKm(
                $points[$i - 1][0],
                $points[$i - 1][1],
                $points[$i][0],
                $points[$i][1],
            );
        }

        return round($km, 2);
    }

    /**
     * Store orders travel through each chosen place, then to the customer.
     * Other orders stay a single pickup-to-delivery leg.
     *
     * @return list<array{0: float, 1: float}>
     */
    public function routePoints(Order $order): array
    {
        $points = [];
        $places = is_array($order->payload) ? ($order->payload['places'] ?? null) : null;
        if ($order->service_type === 'storeOrder' && is_array($places)) {
            foreach ($places as $place) {
                if (! is_array($place) || ! Geo::isValid($place['lat'] ?? null, $place['lng'] ?? null)) {
                    continue;
                }
                $points[] = [(float) $place['lat'], (float) $place['lng']];
            }
        }

        if ($points === [] && Geo::isValid($order->pickup_lat, $order->pickup_lng)) {
            $points[] = [(float) $order->pickup_lat, (float) $order->pickup_lng];
        }

        if (Geo::isValid($order->delivery_lat, $order->delivery_lng)) {
            $points[] = [(float) $order->delivery_lat, (float) $order->delivery_lng];
        }

        return $points;
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    public function estimateFromSnapshot(?array $snapshot, float $distanceKm = 0, bool $isSpecial = false, bool $isPeak = false): float
    {
        if (! is_array($snapshot) || ! isset($snapshot['min_delivery_fee_sar'], $snapshot['price_per_km_sar'])) {
            return 0.0;
        }

        $base = max((float) $snapshot['min_delivery_fee_sar'], $distanceKm * (float) $snapshot['price_per_km_sar']);
        $fee = $base + (float) ($snapshot['service_fee_sar'] ?? 0);

        if ($isSpecial) {
            $fee += (float) ($snapshot['special_order_fee_sar'] ?? 0);
        }
        if ($isPeak) {
            $fee += (float) ($snapshot['peak_hour_fee_sar'] ?? 0);
        }

        return round($fee, 2);
    }

    /**
     * @param  list<mixed>|null  $peakHours
     */
    public function isPeakAt(?array $peakHours, Carbon $at): bool
    {
        if ($peakHours === null || $peakHours === []) {
            return false;
        }

        $local = $at->copy()->timezone('Asia/Riyadh');
        $minutes = ($local->hour * 60) + $local->minute;

        foreach ($peakHours as $window) {
            if (! is_array($window)) {
                continue;
            }
            $start = $this->clockMinutes($window['start'] ?? $window['from'] ?? null);
            $end = $this->clockMinutes($window['end'] ?? $window['to'] ?? null);
            if ($start === null || $end === null) {
                continue;
            }
            $inside = $start <= $end
                ? $minutes >= $start && $minutes < $end
                : $minutes >= $start || $minutes < $end;
            if ($inside) {
                return true;
            }
        }

        return false;
    }

    private function hasActiveSubscription(Captain $captain): bool
    {
        return DriverSubscription::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->exists();
    }

    private function clockMinutes(mixed $clock): ?int
    {
        if (! is_string($clock) || ! preg_match('/^(\d{1,2}):(\d{2})$/', $clock, $parts)) {
            return null;
        }

        $hour = (int) $parts[1];
        $minute = (int) $parts[2];
        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return ($hour * 60) + $minute;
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
            'peak_hours_json' => $rule->peak_hours_json,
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
