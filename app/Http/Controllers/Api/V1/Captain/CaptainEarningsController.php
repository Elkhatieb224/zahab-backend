<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\EarningEntry;
use App\Services\Earnings\EarningService;
use App\Services\Withdrawals\WithdrawalService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainEarningsController extends Controller
{
    use ApiResponses;

    private const DAY_LABELS = [
        Carbon::SATURDAY => 'س',
        Carbon::SUNDAY => 'ح',
        Carbon::MONDAY => 'ن',
        Carbon::TUESDAY => 'ث',
        Carbon::WEDNESDAY => 'ر',
        Carbon::THURSDAY => 'خ',
        Carbon::FRIDAY => 'ج',
    ];

    public function index(Request $request, WithdrawalService $withdrawals, EarningService $earnings): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $earnings->settleMissingPurchaseReimbursements($captain->user_id);

        $range = $request->string('range', 'week')->toString();
        if (! in_array($range, ['day', 'week', 'month'], true)) {
            $range = 'week';
        }

        $tz = (string) config('zahab.timezone', 'Asia/Riyadh');
        $now = now($tz);
        [$periodStart, $periodEnd] = $this->periodBounds($range, $now);
        [$chartStart, $chartEnd] = $this->chartBounds($range, $now);

        $fareTotal = $this->fareSum($captain->user_id, $periodStart, $periodEnd);
        $purchaseTotal = $this->purchaseSum($captain->user_id, $periodStart, $periodEnd, 'available');
        $purchaseCashTotal = $this->purchaseSum($captain->user_id, $periodStart, $periodEnd, 'collected_cash');
        $rewardTotal = $this->rewardSum($captain->user_id, $periodStart, $periodEnd);
        $deductionTotal = $this->deductionSum($captain->user_id, $periodStart, $periodEnd);
        $available = $withdrawals->availableSar($captain->user_id);
        if (bccomp($available, '0', 2) < 0) {
            $available = '0.00';
        }

        $rows = EarningEntry::query()
            ->with('order')
            ->where('captain_user_id', $captain->user_id)
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->ok([
            'available_sar' => $available,
            'pending_sar' => number_format((float) EarningEntry::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('status', 'pending')
                ->sum('net_sar'), 2, '.', ''),
            'currency' => 'SAR',
            'range' => $range,
            'period_net_sar' => number_format($fareTotal, 2, '.', ''),
            'period_purchases_sar' => number_format($purchaseTotal, 2, '.', ''),
            'period_purchases_cash_sar' => number_format($purchaseCashTotal, 2, '.', ''),
            'period_rewards_sar' => number_format($rewardTotal, 2, '.', ''),
            'period_deductions_sar' => number_format($deductionTotal, 2, '.', ''),
            'period_total_sar' => number_format($fareTotal + $rewardTotal - $deductionTotal, 2, '.', ''),
            'chart' => $this->chart($captain->user_id, $chartStart, $chartEnd, $now, $range),
            'entries' => $rows->through(fn (EarningEntry $row) => [
                'id' => $row->id,
                'order_id' => $row->order?->public_id,
                'kind' => $row->kind,
                'gross_sar' => number_format((float) $row->gross_sar, 2, '.', ''),
                'commission_sar' => number_format((float) $row->commission_sar, 2, '.', ''),
                'net_sar' => number_format((float) $row->net_sar, 2, '.', ''),
                'status' => $row->status,
                'created_at' => optional($row->created_at)?->toIso8601String(),
            ])->items(),
            'meta' => [
                'page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function periodBounds(string $range, Carbon $now): array
    {
        return match ($range) {
            'day' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            default => [
                $now->copy()->startOfWeek(Carbon::SATURDAY),
                $now->copy()->startOfWeek(Carbon::SATURDAY)->addDays(6)->endOfDay(),
            ],
        };
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function chartBounds(string $range, Carbon $now): array
    {
        return match ($range) {
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'week' => [
                $now->copy()->startOfWeek(Carbon::SATURDAY),
                $now->copy()->startOfWeek(Carbon::SATURDAY)->addDays(6)->endOfDay(),
            ],
            default => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
        };
    }

    /** @return list<array{date: string, label: string, net_sar: string, current: bool}> */
    private function chart(int $captainUserId, Carbon $start, Carbon $end, Carbon $now, string $range): array
    {
        $bars = [];
        for ($day = $start->copy()->startOfDay(); $day->lte($end); $day->addDay()) {
            $dayEnd = $day->copy()->endOfDay();
            $total = $this->fareSum($captainUserId, $day, $dayEnd)
                + $this->rewardSum($captainUserId, $day, $dayEnd)
                - $this->deductionSum($captainUserId, $day, $dayEnd);
            $bars[] = [
                'date' => $day->toDateString(),
                'label' => $range === 'month' ? (string) $day->day : self::DAY_LABELS[$day->dayOfWeek],
                'net_sar' => number_format($total, 2, '.', ''),
                'current' => $day->isSameDay($now),
            ];
        }

        return $bars;
    }

    private function fareSum(int $captainUserId, Carbon $start, Carbon $end): float
    {
        return (float) EarningEntry::query()
            ->where('captain_user_id', $captainUserId)
            ->where('kind', 'fare')
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->sum('net_sar');
    }

    private function purchaseSum(int $captainUserId, Carbon $start, Carbon $end, string $status): float
    {
        return (float) EarningEntry::query()
            ->where('captain_user_id', $captainUserId)
            ->where('kind', 'purchases')
            ->where('status', $status)
            ->whereBetween('created_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->sum('net_sar');
    }

    private function rewardSum(int $captainUserId, Carbon $start, Carbon $end): float
    {
        return (float) DriverReward::query()
            ->where('captain_user_id', $captainUserId)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->whereBetween('approved_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->sum('amount_sar');
    }

    private function deductionSum(int $captainUserId, Carbon $start, Carbon $end): float
    {
        return (float) DriverDeduction::query()
            ->where('captain_user_id', $captainUserId)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->whereBetween('approved_at', [$start->copy()->utc(), $end->copy()->utc()])
            ->sum('amount_sar');
    }
}
