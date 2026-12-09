<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Models\Captain;
use App\Models\DriverDeduction;
use App\Models\DriverPayout;
use App\Models\DriverReward;
use App\Models\Order;
use App\Services\Finance\LedgerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public function __construct(private readonly LedgerService $ledger) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function financialReport(array $filters = []): array
    {
        [$from, $to] = $this->dateRange($filters);
        $summary = $this->ledger->platformSummary($from, $to);

        $ordersBase = Order::query()
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->when(! empty($filters['service_area_id']), fn ($q) => $q->where('service_area_id', (int) $filters['service_area_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']));

        $ordersCount = (clone $ordersBase)->count();
        $purchasesTotal = (float) (clone $ordersBase)->sum('purchases_amount_sar');
        $deliveryTotal = (float) (clone $ordersBase)->sum('delivery_fee_sar');
        $discountTotal = (float) (clone $ordersBase)->sum('discount_sar');
        $commissionTotal = (float) (clone $ordersBase)->sum('platform_commission_sar');

        return [
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'ledger' => $summary,
            'orders_summary' => [
                'orders_count' => $ordersCount,
                'purchases_amount_sar' => number_format($purchasesTotal, 2, '.', ''),
                'delivery_fee_sar' => number_format($deliveryTotal, 2, '.', ''),
                'discount_sar' => number_format($discountTotal, 2, '.', ''),
                'platform_commission_sar' => number_format($commissionTotal, 2, '.', ''),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function operationalReport(array $filters = []): array
    {
        [$from, $to] = $this->dateRange($filters);

        $base = Order::query()
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->when(! empty($filters['service_area_id']), fn ($q) => $q->where('service_area_id', (int) $filters['service_area_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']));

        $total = (clone $base)->count();
        $completed = (clone $base)->where('status', OrderStatus::Delivered->value)->count();
        $cancelled = (clone $base)->where('status', OrderStatus::Cancelled->value)->count();
        $disputed = (clone $base)->where('is_disputed', true)->count();

        $deliveredOrders = (clone $base)
            ->where('status', OrderStatus::Delivered->value)
            ->whereNotNull('completed_at')
            ->get(['created_at', 'picked_up_at', 'completed_at']);

        $avgFulfillmentMin = 0.0;
        $avgDeliveryMin = 0.0;
        $delayedCount = 0;

        if ($deliveredOrders->isNotEmpty()) {
            $fulfillmentMinutes = [];
            $deliveryMinutes = [];
            foreach ($deliveredOrders as $o) {
                $totalMin = max(0, $o->created_at->diffInMinutes($o->completed_at));
                $fulfillmentMinutes[] = $totalMin;
                if ($totalMin > 60) {
                    $delayedCount++;
                }
                if ($o->picked_up_at) {
                    $deliveryMinutes[] = max(0, $o->picked_up_at->diffInMinutes($o->completed_at));
                }
            }
            $avgFulfillmentMin = round(array_sum($fulfillmentMinutes) / count($fulfillmentMinutes), 1);
            if ($deliveryMinutes !== []) {
                $avgDeliveryMin = round(array_sum($deliveryMinutes) / count($deliveryMinutes), 1);
            }
        }

        $byService = (clone $base)
            ->select('service_type', DB::raw('COUNT(*) as total'), DB::raw('SUM(delivery_fee_sar) as delivery_sar'))
            ->groupBy('service_type')
            ->get();

        $byArea = (clone $base)
            ->select('service_area_id', DB::raw('COUNT(*) as total'), DB::raw('SUM(delivery_fee_sar) as delivery_sar'))
            ->groupBy('service_area_id')
            ->with('serviceArea')
            ->get();

        return [
            'total_orders' => $total,
            'completed_orders' => $completed,
            'cancelled_orders' => $cancelled,
            'disputed_orders' => $disputed,
            'delayed_orders' => $delayedCount,
            'completion_rate' => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
            'avg_fulfillment_minutes' => $avgFulfillmentMin,
            'avg_delivery_minutes' => $avgDeliveryMin,
            'by_service' => $byService,
            'by_area' => $byArea,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function driversReport(array $filters = []): array
    {
        $query = Captain::query()
            ->with(['user', 'serviceArea'])
            ->when(! empty($filters['driver_type']), fn ($q) => $q->where('driver_type', $filters['driver_type']))
            ->when(! empty($filters['service_area_id']), fn ($q) => $q->where('service_area_id', (int) $filters['service_area_id']));

        $drivers = $query->orderByDesc('trips_count')->limit(100)->get();

        $rows = $drivers->map(function (Captain $driver): array {
            $rewards = (float) DriverReward::query()
                ->where('captain_user_id', $driver->user_id)
                ->where('posting_status', 'posted')
                ->sum('amount_sar');

            $deductions = (float) DriverDeduction::query()
                ->where('captain_user_id', $driver->user_id)
                ->where('posting_status', 'posted')
                ->sum('amount_sar');

            $paid = (float) DriverPayout::query()
                ->where('captain_user_id', $driver->user_id)
                ->where('status', 'paid')
                ->sum('amount_sar');

            $totalAttempts = (int) $driver->trips_count + (int) $driver->cancelled_orders_count;
            $completionRate = $totalAttempts > 0 ? round(($driver->trips_count / $totalAttempts) * 100, 1) : 0;

            return [
                'user_id' => $driver->user_id,
                'full_name' => $driver->full_name,
                'driver_type' => $driver->driver_type ?: Captain::TYPE_INDEPENDENT,
                'area' => $driver->serviceArea?->name_ar ?? '—',
                'trips_count' => (int) $driver->trips_count,
                'cancelled_count' => (int) $driver->cancelled_orders_count,
                'completion_rate' => $completionRate,
                'rating_avg' => $driver->rating_avg !== null ? number_format((float) $driver->rating_avg, 2) : '—',
                'rewards_sar' => number_format($rewards, 2, '.', ''),
                'deductions_sar' => number_format($deductions, 2, '.', ''),
                'paid_sar' => number_format($paid, 2, '.', ''),
                'balance_sar' => $this->ledger->driverLedgerBalance($driver),
            ];
        });

        $companyCount = Captain::query()->where('driver_type', Captain::TYPE_COMPANY)->count();
        $independentCount = Captain::query()->where('driver_type', Captain::TYPE_INDEPENDENT)->count();
        $companyTrips = (int) Captain::query()->where('driver_type', Captain::TYPE_COMPANY)->sum('trips_count');
        $independentTrips = (int) Captain::query()->where('driver_type', Captain::TYPE_INDEPENDENT)->sum('trips_count');

        return [
            'rows' => $rows,
            'comparison' => [
                'company' => [
                    'count' => $companyCount,
                    'trips' => $companyTrips,
                    'avg_rating' => round((float) Captain::query()->where('driver_type', Captain::TYPE_COMPANY)->avg('rating_avg'), 2),
                ],
                'independent' => [
                    'count' => $independentCount,
                    'trips' => $independentTrips,
                    'avg_rating' => round((float) Captain::query()->where('driver_type', Captain::TYPE_INDEPENDENT)->avg('rating_avg'), 2),
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0:?Carbon,1:?Carbon}
     */
    private function dateRange(array $filters): array
    {
        $from = ! empty($filters['from']) ? Carbon::parse($filters['from'], 'Asia/Riyadh')->startOfDay()->utc() : null;
        $to = ! empty($filters['to']) ? Carbon::parse($filters['to'], 'Asia/Riyadh')->endOfDay()->utc() : null;

        return [$from, $to];
    }
}
