<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\ServiceType;
use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\CarRentalLead;
use App\Models\Customer;
use App\Models\Dispute;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderLocation;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Finance\LedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, LedgerService $ledger): View
    {
        $tz = 'Asia/Riyadh';
        $period = in_array($request->string('period')->toString(), ['daily', 'weekly', 'monthly', 'yearly'], true)
            ? $request->string('period')->toString()
            : 'weekly';

        $todayStart = Carbon::now($tz)->startOfDay();
        $todayEnd = Carbon::now($tz)->endOfDay();
        $yesterdayStart = $todayStart->copy()->subDay();
        $yesterdayEnd = $todayEnd->copy()->subDay();

        $start = $todayStart->copy()->utc();
        $end = $todayEnd->copy()->utc();
        $yStart = $yesterdayStart->copy()->utc();
        $yEnd = $yesterdayEnd->copy()->utc();

        [$periodStart, $periodEnd, $prevStart, $prevEnd] = $this->periodBounds($period, $tz);

        // Today & A01 Core KPIs
        $ordersToday = Order::query()->whereBetween('created_at', [$start, $end])->count();
        $ordersYesterday = Order::query()->whereBetween('created_at', [$yStart, $yEnd])->count();

        $inProgressStatuses = array_map(fn (OrderStatus $s) => $s->value, OrderStatus::inProgress());
        $inProgress = Order::query()->whereIn('status', $inProgressStatuses)->count();
        $waitingOffers = Order::query()->where('status', OrderStatus::WaitingOffers->value)->count();

        $completedToday = Order::query()
            ->where('status', OrderStatus::Delivered->value)
            ->whereBetween('completed_at', [$start, $end])
            ->count();
        $cancelledToday = Order::query()
            ->where('status', OrderStatus::Cancelled->value)
            ->whereBetween('cancelled_at', [$start, $end])
            ->count();
        $cancelledYesterday = Order::query()
            ->where('status', OrderStatus::Cancelled->value)
            ->whereBetween('cancelled_at', [$yStart, $yEnd])
            ->count();

        $completionDenom = $completedToday + $cancelledToday;
        $completionRate = $completionDenom > 0
            ? (int) round(($completedToday / $completionDenom) * 100)
            : null;

        // Comprehensive Operational KPIs (real DB queries)
        $totalUsers = Customer::query()->count();
        $newUsersPeriod = User::query()->where('actor_type', 'customer')->whereBetween('created_at', [$periodStart, $periodEnd])->count();
        $activeUsers = User::query()->where('actor_type', 'customer')->where('status', 'active')->count();

        $totalDrivers = Captain::query()->count();
        $companyDrivers = Captain::query()->where('driver_type', Captain::TYPE_COMPANY)->count();
        $independentDrivers = Captain::query()->where('driver_type', Captain::TYPE_INDEPENDENT)->count();
        $onlineDrivers = Captain::query()->where('presence', 'online')->where('kyc_status', 'approved')->count();
        $onTripDrivers = Assignment::query()->where('status', 'active')->distinct()->count('captain_user_id');

        $totalOrders = Order::query()->count();
        $totalCompleted = Order::query()->where('status', OrderStatus::Delivered->value)->count();
        $totalCancelled = Order::query()->where('status', OrderStatus::Cancelled->value)->count();
        $disputedOrders = Order::query()->where('is_disputed', true)->count();

        // Period comparison
        $ordersInPeriod = Order::query()->whereBetween('created_at', [$periodStart, $periodEnd])->count();
        $ordersInPrevPeriod = Order::query()->whereBetween('created_at', [$prevStart, $prevEnd])->count();
        $periodOrdersDelta = $this->deltaPercent($ordersInPeriod, $ordersInPrevPeriod);

        // Comprehensive Financial KPIs (strict separation: purchases != platform revenue)
        $financeSummary = $ledger->platformSummary($periodStart, $periodEnd);
        $commissionToday = number_format((float) FinancialTransaction::query()
            ->where('category', 'platform_commission')
            ->whereBetween('posted_at', [$start, $end])
            ->sum('amount_sar'), 2, '.', '');

        $totalOrderValue = number_format((float) Order::query()->whereBetween('created_at', [$periodStart, $periodEnd])->sum(DB::raw('COALESCE(delivery_fee_sar,0) + COALESCE(purchases_amount_sar,0)')), 2, '.', '');
        $totalDeliveryRevenue = number_format((float) Order::query()->whereBetween('created_at', [$periodStart, $periodEnd])->sum('delivery_fee_sar'), 2, '.', '');
        $totalPurchasesValue = number_format((float) Order::query()->whereBetween('created_at', [$periodStart, $periodEnd])->sum('purchases_amount_sar'), 2, '.', '');
        $totalRewards = number_format((float) DriverReward::query()->where('posting_status', 'posted')->whereBetween('created_at', [$periodStart, $periodEnd])->sum('amount_sar'), 2, '.', '');
        $totalDeductions = number_format((float) DriverDeduction::query()->where('posting_status', 'posted')->whereBetween('created_at', [$periodStart, $periodEnd])->sum('amount_sar'), 2, '.', '');
        $totalRefunds = number_format((float) Refund::query()->where('status', 'processed')->whereBetween('created_at', [$periodStart, $periodEnd])->sum('amount_sar'), 2, '.', '');

        $driverCredits = (float) FinancialTransaction::query()
            ->whereIn('account_scope', ['driver_independent', 'driver_company'])
            ->where('direction', 'credit')
            ->sum('amount_sar');
        $driverDebits = (float) FinancialTransaction::query()
            ->whereIn('account_scope', ['driver_independent', 'driver_company'])
            ->where('direction', 'debit')
            ->sum('amount_sar');
        $driverLiabilities = number_format(max(0, $driverCredits - $driverDebits), 2, '.', '');

        $commissionRule = Setting::query()->find('commission.rule');
        $commissionDefined = (is_array($commissionRule?->value_json) && ($commissionRule->value_json['defined'] ?? false) === true)
            || \App\Models\PricingRule::query()->where('is_active', true)->where('platform_commission_value', '>', 0)->exists();

        $serviceMix = $this->serviceMix($periodStart, $periodEnd, max(1, $ordersInPeriod));
        $chartSeries = $this->chartSeries($period, $tz);
        $chartTotal = array_sum(array_column($chartSeries, 'count'));
        $chartAvg = count($chartSeries) > 0 ? (int) round($chartTotal / count($chartSeries)) : 0;

        $ordersByStatus = Order::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $topAreas = Order::query()
            ->select('service_area_id', DB::raw('COUNT(*) as orders_count'), DB::raw('SUM(delivery_fee_sar) as delivery_sar'))
            ->whereNotNull('service_area_id')
            ->groupBy('service_area_id')
            ->with('serviceArea')
            ->orderByDesc('orders_count')
            ->limit(5)
            ->get();

        $topDrivers = Captain::query()
            ->with('serviceArea')
            ->orderByDesc('trips_count')
            ->limit(5)
            ->get();

        // Real active order locations (NO hardcoded fake dots!)
        $liveLocations = OrderLocation::query()
            ->with(['order', 'captain'])
            ->where('is_current', true)
            ->whereHas('order', fn ($q) => $q->whereIn('status', $inProgressStatuses))
            ->latest('recorded_at')
            ->limit(12)
            ->get();

        $latestOrders = Order::query()
            ->with(['customerProfile', 'assignment.captain.captain', 'serviceArea'])
            ->latest('id')
            ->limit(8)
            ->get();

        $latestTransactions = FinancialTransaction::query()
            ->with(['order', 'captain'])
            ->latest('id')
            ->limit(8)
            ->get();

        // Operational & Financial Alerts
        $alerts = [
            'pending_kyc' => Captain::query()->whereIn('kyc_status', ['submitted', 'in_review'])->count(),
            'pending_withdrawals' => Withdrawal::query()->where('status', 'requested')->count(),
            'open_disputes' => Dispute::query()->whereIn('status', ['open', 'in_progress', 'escalated'])->count(),
            'purchase_discrepancies' => Order::query()->where('reconciliation_status', 'discrepancy')->count(),
            'pending_rewards' => DriverReward::query()->where('approval_status', 'pending')->count(),
            'pending_refunds' => Refund::query()->where('status', 'pending')->count(),
        ];

        $mapsKeySetting = Setting::query()->find('maps.google_api_key');

        return view('admin.dashboard', [
            'period' => $period,
            'kpis' => [
                'orders_today' => $ordersToday,
                'orders_delta_pct' => $this->deltaPercent($ordersToday, $ordersYesterday),
                'in_progress' => $inProgress,
                'waiting_offers' => $waitingOffers,
                'completed' => $completedToday,
                'completion_rate' => $completionRate,
                'cancelled' => $cancelledToday,
                'cancelled_vs_yesterday' => $cancelledYesterday - $cancelledToday,
                'commission_today' => $commissionToday,
                'commission_defined' => $commissionDefined,
            ],
            'ops' => [
                'total_users' => $totalUsers,
                'new_users' => $newUsersPeriod,
                'active_users' => $activeUsers,
                'total_drivers' => $totalDrivers,
                'company_drivers' => $companyDrivers,
                'independent_drivers' => $independentDrivers,
                'online_drivers' => $onlineDrivers,
                'on_trip_drivers' => $onTripDrivers,
                'total_orders' => $totalOrders,
                'total_completed' => $totalCompleted,
                'total_cancelled' => $totalCancelled,
                'disputed_orders' => $disputedOrders,
                'period_orders' => $ordersInPeriod,
                'period_orders_delta' => $periodOrdersDelta,
            ],
            'fin' => [
                'total_order_value' => $totalOrderValue,
                'delivery_revenue' => $totalDeliveryRevenue,
                'platform_revenue' => $financeSummary['platform_revenue'],
                'platform_commissions' => $financeSummary['platform_commissions'],
                'purchases_value' => $totalPurchasesValue,
                'rewards' => $totalRewards,
                'deductions' => $totalDeductions,
                'driver_liabilities' => $driverLiabilities,
                'refunds' => $totalRefunds,
            ],
            'serviceMix' => $serviceMix,
            'weekSeries' => $chartSeries,
            'weekTotal' => $chartTotal,
            'weekAvg' => $chartAvg,
            'onlineCaptains' => $onlineDrivers,
            'ordersByStatus' => $ordersByStatus,
            'topAreas' => $topAreas,
            'topDrivers' => $topDrivers,
            'liveLocations' => $liveLocations,
            'latestOrders' => $latestOrders,
            'latestTransactions' => $latestTransactions,
            'alerts' => $alerts,
            'mapsConfigured' => (bool) ($mapsKeySetting?->getSecretValue()),
        ]);
    }

    /**
     * @return array{0:Carbon,1:Carbon,2:Carbon,3:Carbon}
     */
    private function periodBounds(string $period, string $tz): array
    {
        $now = Carbon::now($tz);

        return match ($period) {
            'daily' => [
                $now->copy()->startOfDay()->utc(),
                $now->copy()->endOfDay()->utc(),
                $now->copy()->subDay()->startOfDay()->utc(),
                $now->copy()->subDay()->endOfDay()->utc(),
            ],
            'monthly' => [
                $now->copy()->startOfMonth()->utc(),
                $now->copy()->endOfMonth()->utc(),
                $now->copy()->subMonth()->startOfMonth()->utc(),
                $now->copy()->subMonth()->endOfMonth()->utc(),
            ],
            'yearly' => [
                $now->copy()->startOfYear()->utc(),
                $now->copy()->endOfYear()->utc(),
                $now->copy()->subYear()->startOfYear()->utc(),
                $now->copy()->subYear()->endOfYear()->utc(),
            ],
            default => [
                $now->copy()->subDays(6)->startOfDay()->utc(),
                $now->copy()->endOfDay()->utc(),
                $now->copy()->subDays(13)->startOfDay()->utc(),
                $now->copy()->subDays(7)->endOfDay()->utc(),
            ],
        };
    }

    private function deltaPercent(int $current, int $previous): ?int
    {
        if ($previous === 0) {
            return $current > 0 ? 100 : null;
        }

        return (int) round((($current - $previous) / $previous) * 100);
    }

    /**
     * @return list<array{key:string,label:string,icon:string,chip:string,color:string,count:int,pct:int}>
     */
    private function serviceMix(Carbon $start, Carbon $end, int $denomBase): array
    {
        $counts = Order::query()
            ->selectRaw('service_type, COUNT(*) as c')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('service_type')
            ->pluck('c', 'service_type');

        $store = (int) ($counts[ServiceType::StoreOrder->value] ?? 0);
        $deliver = (int) ($counts[ServiceType::DeliverItem->value] ?? 0);
        $car = (int) ($counts[ServiceType::CarPeople->value] ?? 0)
            + (int) ($counts[ServiceType::CarGoods->value] ?? 0);
        $gas = (int) ($counts[ServiceType::GasWater->value] ?? 0);
        $rental = Schema::hasTable('car_rental_leads')
            ? CarRentalLead::query()->whereBetween('created_at', [$start, $end])->count()
            : 0;

        $rows = [
            ['key' => 'store', 'label' => 'اطلب من محل', 'icon' => 'icon-store.svg', 'chip' => 'var(--zh-primary-50)', 'color' => 'var(--zh-primary)', 'count' => $store],
            ['key' => 'deliver', 'label' => 'وصّل غرض', 'icon' => 'icon-box.svg', 'chip' => 'var(--zh-yellow-50)', 'color' => '#ffc21b', 'count' => $deliver],
            ['key' => 'car', 'label' => 'طلبات السيارة', 'icon' => 'icon-car.svg', 'chip' => 'var(--zh-primary-100)', 'color' => 'var(--zh-action-dark)', 'count' => $car],
            ['key' => 'gas', 'label' => 'الغاز والمياه', 'icon' => 'icon-gas.svg', 'chip' => 'var(--zh-orange-50)', 'color' => 'var(--zh-orange)', 'count' => $gas],
            ['key' => 'rental', 'label' => 'تأجير سيارة', 'icon' => 'icon-whatsapp.svg', 'chip' => 'var(--zh-success-50)', 'color' => 'var(--zh-success)', 'count' => $rental],
        ];

        $denom = max($denomBase, 1);

        return array_map(function (array $row) use ($denom) {
            $row['pct'] = (int) round(($row['count'] / $denom) * 100);

            return $row;
        }, $rows);
    }

    /**
     * @return list<array{label:string,count:int,is_today:bool}>
     */
    private function chartSeries(string $period, string $tz): array
    {
        $dayNames = [0 => 'الأحد', 1 => 'الإثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت'];
        $series = [];
        $now = Carbon::now($tz);

        if ($period === 'daily') {
            $today = $now->copy()->startOfDay();
            for ($h = 0; $h < 24; $h += 4) {
                $s = $today->copy()->addHours($h);
                $e = $s->copy()->addHours(4)->subSecond();
                $series[] = [
                    'label' => sprintf('%02d:00', $h),
                    'count' => Order::query()->whereBetween('created_at', [$s->utc(), $e->utc()])->count(),
                    'is_today' => $now->hour >= $h && $now->hour < $h + 4,
                ];
            }

            return $series;
        }

        if ($period === 'monthly') {
            for ($w = 3; $w >= 0; $w--) {
                $s = $now->copy()->subWeeks($w)->startOfWeek();
                $e = $s->copy()->endOfWeek();
                $series[] = [
                    'label' => $s->format('d/m'),
                    'count' => Order::query()->whereBetween('created_at', [$s->utc(), $e->utc()])->count(),
                    'is_today' => $w === 0,
                ];
            }

            return $series;
        }

        if ($period === 'yearly') {
            for ($m = 5; $m >= 0; $m--) {
                $s = $now->copy()->subMonths($m)->startOfMonth();
                $e = $s->copy()->endOfMonth();
                $series[] = [
                    'label' => $s->format('Y-m'),
                    'count' => Order::query()->whereBetween('created_at', [$s->utc(), $e->utc()])->count(),
                    'is_today' => $m === 0,
                ];
            }

            return $series;
        }

        $today = $now->copy()->startOfDay();
        for ($i = 6; $i >= 0; $i--) {
            $day = $today->copy()->subDays($i);
            $series[] = [
                'label' => $dayNames[$day->dayOfWeek] ?? $day->format('D'),
                'count' => Order::query()->whereBetween('created_at', [$day->copy()->utc(), $day->copy()->endOfDay()->utc()])->count(),
                'is_today' => $i === 0,
            ];
        }

        return $series;
    }
}
