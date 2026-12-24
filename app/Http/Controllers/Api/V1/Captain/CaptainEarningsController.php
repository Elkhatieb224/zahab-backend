<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\EarningEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainEarningsController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $captain = $request->user()->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $available = EarningEntry::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'available')
            ->sum('net_sar');
        $pending = EarningEntry::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'pending')
            ->sum('net_sar');

        $rows = EarningEntry::query()
            ->with('order')
            ->where('captain_user_id', $captain->user_id)
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->ok([
            'available_sar' => number_format((float) $available, 2, '.', ''),
            'pending_sar' => number_format((float) $pending, 2, '.', ''),
            'currency' => 'SAR',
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
}
