<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainRewardsController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $query = DriverReward::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->latest('id');

        $monthTotal = (clone $query)
            ->where('approved_at', '>=', now()->startOfMonth())
            ->sum('amount_sar');

        $rows = $query->paginate($this->perPage($request));

        $deductions = DriverDeduction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->latest('approved_at')
            ->limit($this->perPage($request))
            ->get();

        $deductionMonthTotal = DriverDeduction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->where('approved_at', '>=', now()->startOfMonth())
            ->sum('amount_sar');

        return $this->ok([
            'month_total_sar' => number_format((float) $monthTotal, 2, '.', ''),
            'deduction_month_total_sar' => number_format((float) $deductionMonthTotal, 2, '.', ''),
            'currency' => 'SAR',
            'entries' => $rows->through(fn (DriverReward $row) => [
                'id' => $row->id,
                'kind' => 'reward',
                'category' => $row->category,
                'reason' => $row->reason,
                'amount_sar' => number_format((float) $row->amount_sar, 2, '.', ''),
                'approved_at' => optional($row->approved_at)?->toIso8601String(),
            ])->items(),
            'deductions' => $deductions->map(fn (DriverDeduction $row) => [
                'id' => $row->id,
                'kind' => 'deduction',
                'category' => $row->category,
                'reason' => $row->reason,
                'amount_sar' => number_format((float) $row->amount_sar, 2, '.', ''),
                'approved_at' => optional($row->approved_at)?->toIso8601String(),
            ])->values(),
            'meta' => [
                'page' => $rows->currentPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }
}
