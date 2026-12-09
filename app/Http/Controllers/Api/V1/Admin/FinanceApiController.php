<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\Dispute;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\DriverSettlement;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Policy;
use App\Models\PricingRule;
use App\Models\Refund;
use App\Models\ServiceArea;
use App\Services\Disputes\DisputeService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\RefundService;
use App\Services\Finance\SettlementService;
use App\Services\Pricing\PricingService;
use App\Services\Reports\ReportService;
use App\Services\Rewards\RewardPenaltyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class FinanceApiController extends Controller
{
    use ApiResponses;

    public function ledger(Request $request, LedgerService $ledger): JsonResponse
    {
        return $this->ok([
            'summary' => $ledger->platformSummary(),
            'transactions' => FinancialTransaction::query()->latest('id')->paginate(25),
        ]);
    }

    public function grantReward(Request $request, RewardPenaltyService $service): JsonResponse
    {
        $data = $request->validate([
            'captain_user_ids' => ['required', 'array', 'min:1'],
            'captain_user_ids.*' => ['integer', 'exists:captains,user_id'],
            'category' => ['required', 'string', 'max:48'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
            'auto_approve' => ['nullable', 'boolean'],
        ]);

        try {
            $created = $service->createRewards($data, $data['captain_user_ids'], (int) $request->user()->id, (bool) ($data['auto_approve'] ?? false));
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_reward', $e->getMessage(), 422);
        }

        return $this->created($created);
    }

    public function applyDeduction(Request $request, RewardPenaltyService $service): JsonResponse
    {
        $data = $request->validate([
            'captain_user_ids' => ['required', 'array', 'min:1'],
            'captain_user_ids.*' => ['integer', 'exists:captains,user_id'],
            'category' => ['required', 'string', 'max:48'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
            'auto_approve' => ['nullable', 'boolean'],
        ]);

        try {
            $created = $service->createDeductions($data, $data['captain_user_ids'], (int) $request->user()->id, (bool) ($data['auto_approve'] ?? false));
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_deduction', $e->getMessage(), 422);
        }

        return $this->created($created);
    }

    public function reverseReward(Request $request, DriverReward $reward, RewardPenaltyService $service): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            return $this->ok($service->reverseReward($reward, $data['reason'], (int) $request->user()->id));
        } catch (InvalidArgumentException $e) {
            return $this->error('reverse_failed', $e->getMessage(), 422);
        }
    }

    public function reverseDeduction(Request $request, DriverDeduction $deduction, RewardPenaltyService $service): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            return $this->ok($service->reverseDeduction($deduction, $data['reason'], (int) $request->user()->id));
        } catch (InvalidArgumentException $e) {
            return $this->error('reverse_failed', $e->getMessage(), 422);
        }
    }

    public function createSettlement(Request $request, SettlementService $settlements): JsonResponse
    {
        $data = $request->validate([
            'captain_user_id' => ['required', 'exists:captains,user_id'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date'],
            'manual_amount_sar' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $captain = Captain::query()->findOrFail($data['captain_user_id']);

        try {
            $settlement = $captain->isCompanyDriver()
                ? $settlements->createCompanySettlement($captain, $data['period_start'], $data['period_end'], (int) $request->user()->id, $data['manual_amount_sar'] ?? null, $data['notes'] ?? null)
                : $settlements->createIndependentSettlement($captain, $data['period_start'], $data['period_end'], (int) $request->user()->id, $data['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return $this->error('settlement_failed', $e->getMessage(), 422);
        }

        return $this->created($settlement);
    }

    public function approveSettlement(Request $request, DriverSettlement $settlement, SettlementService $settlements): JsonResponse
    {
        try {
            return $this->ok($settlements->approveSettlement($settlement, (int) $request->user()->id));
        } catch (InvalidArgumentException $e) {
            return $this->error('approve_failed', $e->getMessage(), 422);
        }
    }

    public function executePayout(Request $request, DriverSettlement $settlement, SettlementService $settlements): JsonResponse
    {
        $data = $request->validate([
            'transfer_reference' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            return $this->created($settlements->executePayout($settlement, $data['transfer_reference'], (int) $request->user()->id, null, $data['notes'] ?? null));
        } catch (InvalidArgumentException $e) {
            return $this->error('payout_failed', $e->getMessage(), 422);
        }
    }

    public function requestRefund(Request $request, RefundService $refunds): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'exists:orders,id'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'destination' => ['required', 'in:original_method,wallet'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $order = Order::query()->findOrFail($data['order_id']);

        try {
            return $this->created($refunds->request($order, (float) $data['amount_sar'], $data['reason'], $data['destination'], (int) $request->user()->id));
        } catch (InvalidArgumentException $e) {
            return $this->error('refund_failed', $e->getMessage(), 422);
        }
    }

    public function processRefund(Request $request, Refund $refund, RefundService $refunds): JsonResponse
    {
        try {
            return $this->ok($refunds->approveAndProcess($refund, (int) $request->user()->id));
        } catch (InvalidArgumentException $e) {
            return $this->error('refund_failed', $e->getMessage(), 422);
        }
    }

    public function pricing(PricingService $pricing): JsonResponse
    {
        return $this->ok(PricingRule::query()->with('serviceArea')->latest('id')->get());
    }

    public function policies(): JsonResponse
    {
        return $this->ok(Policy::query()->with('currentVersion')->orderBy('id')->get());
    }

    public function areas(): JsonResponse
    {
        return $this->ok(ServiceArea::query()->withCount(['orders', 'captains'])->get());
    }

    public function disputes(): JsonResponse
    {
        return $this->ok(Dispute::query()->with(['order', 'complainant'])->latest('id')->paginate(25));
    }

    public function resolveDispute(Request $request, Dispute $dispute, DisputeService $service): JsonResponse
    {
        $data = $request->validate([
            'final_decision' => ['required', 'string', 'max:1000'],
            'decision_reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->ok($service->resolveAndClose($dispute, $data['final_decision'], $data['decision_reason'], (int) $request->user()->id));
    }

    public function financialReport(Request $request, ReportService $reports): JsonResponse
    {
        return $this->ok($reports->financialReport($request->only(['from', 'to', 'service_area_id', 'status'])));
    }
}
