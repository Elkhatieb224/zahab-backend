<?php

namespace App\Services\Finance;

use App\Models\Captain;
use App\Models\DriverCompensationPlan;
use App\Models\DriverDeduction;
use App\Models\DriverPayout;
use App\Models\DriverReward;
use App\Models\DriverSettlement;
use App\Models\DriverSettlementOrder;
use App\Models\DriverShift;
use App\Models\EarningEntry;
use App\Models\FinancialTransaction;
use App\Services\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Manages driver settlements and payouts with STRICT separation between:
 * - Company Drivers (contract/salary/shift/hourly/manual compensation — NEVER per-order)
 * - Independent Drivers (unsettled completed orders + rewards - deductions - commissions)
 */
class SettlementService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Create a settlement for an INDEPENDENT driver from unsettled delivered orders + posted rewards - posted deductions.
     * Prevents settling any order twice!
     */
    public function createIndependentSettlement(
        Captain $captain,
        string $periodStart,
        string $periodEnd,
        int $adminId,
        ?string $notes = null,
    ): DriverSettlement {
        if ($captain->isCompanyDriver()) {
            throw new InvalidArgumentException('لا يمكن تشغيل تسوية طلبات المستقلين لسائق تابع للشركة.');
        }

        $start = Carbon::parse($periodStart)->startOfDay();
        $end = Carbon::parse($periodEnd)->endOfDay();

        return DB::transaction(function () use ($captain, $start, $end, $adminId, $notes) {
            $alreadySettledOrderIds = DriverSettlementOrder::query()->pluck('order_id')->all();

            $earnings = EarningEntry::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('kind', 'fare')
                ->where('status', 'available')
                ->whereBetween('created_at', [$start, $end])
                ->when($alreadySettledOrderIds !== [], fn ($q) => $q->whereNotIn('order_id', $alreadySettledOrderIds))
                ->get();

            $purchaseEntries = EarningEntry::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('kind', 'purchases')
                ->where('status', 'available')
                ->whereBetween('created_at', [$start, $end])
                ->when($alreadySettledOrderIds !== [], fn ($q) => $q->whereNotIn('order_id', $alreadySettledOrderIds))
                ->get();
            $purchasesByOrder = $purchaseEntries->keyBy('order_id');

            $gross = round((float) $earnings->sum('gross_sar'), 2);
            $commission = round((float) $earnings->sum('commission_sar'), 2);
            $orderNet = round((float) $earnings->sum('net_sar') + (float) $purchaseEntries->sum('net_sar'), 2);

            $rewards = round((float) DriverReward::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('posting_status', 'posted')
                ->whereBetween('created_at', [$start, $end])
                ->sum('amount_sar'), 2);

            $deductions = round((float) DriverDeduction::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('posting_status', 'posted')
                ->whereBetween('created_at', [$start, $end])
                ->sum('amount_sar'), 2);

            if ($earnings->isEmpty() && $purchaseEntries->isEmpty() && $rewards <= 0 && $deductions <= 0) {
                throw new InvalidArgumentException('لا توجد طلبات غير مسوّاة أو حركات مالية متاحة للتسوية في هذه الفترة.');
            }

            $netPayable = round(max(0, $orderNet + $rewards - $deductions), 2);

            $settlement = DriverSettlement::query()->create([
                'captain_user_id' => $captain->user_id,
                'driver_type' => Captain::TYPE_INDEPENDENT,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'gross_earnings_sar' => $gross,
                'commission_sar' => $commission,
                'rewards_sar' => $rewards,
                'deductions_sar' => $deductions,
                'net_payable_sar' => $netPayable,
                'status' => 'pending_approval',
                'notes' => $notes,
                'created_by_admin_id' => $adminId,
            ]);

            $settledOrderIds = [];
            foreach ($earnings as $entry) {
                if ($entry->order_id) {
                    $purchaseNet = (float) ($purchasesByOrder->get($entry->order_id)?->net_sar ?? 0);
                    DriverSettlementOrder::query()->create([
                        'settlement_id' => $settlement->id,
                        'order_id' => $entry->order_id,
                        'driver_net_sar' => round((float) $entry->net_sar + $purchaseNet, 2),
                        'created_at' => now(),
                    ]);
                    $settledOrderIds[] = $entry->order_id;
                }
            }
            foreach ($purchaseEntries as $entry) {
                if ($entry->order_id && ! in_array($entry->order_id, $settledOrderIds, true)) {
                    DriverSettlementOrder::query()->create([
                        'settlement_id' => $settlement->id,
                        'order_id' => $entry->order_id,
                        'driver_net_sar' => $entry->net_sar,
                        'created_at' => now(),
                    ]);
                }
            }

            $this->audit->log(
                action: 'settlement.create.independent',
                entityType: 'driver_settlement',
                entityId: (string) $settlement->id,
                after: $settlement->only(['settlement_number', 'captain_user_id', 'gross_earnings_sar', 'commission_sar', 'rewards_sar', 'deductions_sar', 'net_payable_sar', 'status']),
                reason: $notes,
                actorAdminId: $adminId,
            );

            return $settlement->fresh('orders');
        });
    }

    /**
     * Create a settlement for a COMPANY driver based on their approved Compensation Plan (salary / shift / hour / custom / manual).
     * NEVER applies independent order commission or per-order delivery pay.
     */
    public function createCompanySettlement(
        Captain $captain,
        string $periodStart,
        string $periodEnd,
        int $adminId,
        ?float $manualAmountSar = null,
        ?string $notes = null,
    ): DriverSettlement {
        if (! $captain->isCompanyDriver()) {
            throw new InvalidArgumentException('لا يمكن تشغيل تسوية تعويضات الشركة لسائق مستقل.');
        }

        $start = Carbon::parse($periodStart)->startOfDay();
        $end = Carbon::parse($periodEnd)->endOfDay();

        $plan = DriverCompensationPlan::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'approved')
            ->latest('effective_from')
            ->first();

        if (! $plan && $manualAmountSar === null) {
            throw new InvalidArgumentException('لا توجد خطة تعويض معتمدة لسائق الشركة ولم يتم إدخال مبلغ تسوية يدوي. يرجى اعتماد خطة تعويض في ملف السائق أو إدخال مبلغ التسوية اليدوي.');
        }

        return DB::transaction(function () use ($captain, $plan, $start, $end, $adminId, $manualAmountSar, $notes) {
            $baseComp = 0.0;
            if ($manualAmountSar !== null) {
                $baseComp = round(max(0, $manualAmountSar), 2);
            } elseif ($plan) {
                $baseComp = match ($plan->plan_type) {
                    'monthly_salary', 'custom_contract' => round((float) $plan->base_amount_sar, 2),
                    'per_shift' => round(
                        DriverShift::query()
                            ->where('captain_user_id', $captain->user_id)
                            ->where('status', 'completed')
                            ->whereBetween('shift_date', [$start->toDateString(), $end->toDateString()])
                            ->count() * (float) ($plan->shift_rate_sar ?? 0),
                        2
                    ),
                    'per_hour' => round(
                        (float) DriverShift::query()
                            ->where('captain_user_id', $captain->user_id)
                            ->where('status', 'completed')
                            ->whereBetween('shift_date', [$start->toDateString(), $end->toDateString()])
                            ->sum('hours_worked') * (float) ($plan->hourly_rate_sar ?? 0),
                        2
                    ),
                    default => round((float) $plan->base_amount_sar, 2),
                };
            }

            $rewards = round((float) DriverReward::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('posting_status', 'posted')
                ->whereBetween('created_at', [$start, $end])
                ->sum('amount_sar'), 2);

            $deductions = round((float) DriverDeduction::query()
                ->where('captain_user_id', $captain->user_id)
                ->where('posting_status', 'posted')
                ->whereBetween('created_at', [$start, $end])
                ->sum('amount_sar'), 2);

            $netPayable = round(max(0, $baseComp + $rewards - $deductions), 2);

            $settlement = DriverSettlement::query()->create([
                'captain_user_id' => $captain->user_id,
                'driver_type' => Captain::TYPE_COMPANY,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'gross_earnings_sar' => $baseComp,
                'commission_sar' => 0, // NEVER apply commission to company drivers
                'rewards_sar' => $rewards,
                'deductions_sar' => $deductions,
                'net_payable_sar' => $netPayable,
                'status' => 'pending_approval',
                'notes' => $notes ?? ($plan ? 'خطة تعويض معتمدة: '.$plan->plan_type : 'تسوية يدوية معتمدة'),
                'created_by_admin_id' => $adminId,
            ]);

            $this->audit->log(
                action: 'settlement.create.company',
                entityType: 'driver_settlement',
                entityId: (string) $settlement->id,
                after: $settlement->only(['settlement_number', 'captain_user_id', 'gross_earnings_sar', 'rewards_sar', 'deductions_sar', 'net_payable_sar', 'status']),
                reason: $notes,
                actorAdminId: $adminId,
            );

            return $settlement;
        });
    }

    public function approveSettlement(DriverSettlement $settlement, int $adminId): DriverSettlement
    {
        if (! in_array($settlement->status, ['draft', 'pending_approval'], true)) {
            throw new InvalidArgumentException('التسوية ليست بانتظار الاعتماد.');
        }

        return DB::transaction(function () use ($settlement, $adminId) {
            $settlement->update([
                'status' => 'approved',
                'approved_by_admin_id' => $adminId,
                'approved_at' => now(),
            ]);

            if ($settlement->driver_type === Captain::TYPE_COMPANY && (float) $settlement->gross_earnings_sar > 0) {
                $this->ledger->post([
                    'idempotency_key' => 'company_settlement:approve:'.$settlement->id,
                    'category' => 'company_driver_compensation',
                    'account_scope' => 'driver_company',
                    'direction' => 'credit',
                    'amount_sar' => (float) $settlement->gross_earnings_sar,
                    'captain_user_id' => $settlement->captain_user_id,
                    'reference_type' => 'driver_settlement',
                    'reference_id' => $settlement->id,
                    'description' => 'تعويض سائق شركة معتمد ('.$settlement->settlement_number.')',
                    'created_by_admin_id' => $adminId,
                ]);
            }

            $this->audit->log(
                action: 'settlement.approve',
                entityType: 'driver_settlement',
                entityId: (string) $settlement->id,
                after: ['status' => 'approved', 'net_payable_sar' => (string) $settlement->net_payable_sar],
                actorAdminId: $adminId,
            );

            return $settlement->refresh();
        });
    }

    /**
     * Execute payout ONLY for an approved settlement.
     */
    public function executePayout(
        DriverSettlement $settlement,
        string $transferReference,
        int $adminId,
        ?string $proofPath = null,
        ?string $notes = null,
    ): DriverPayout {
        if ($settlement->status !== 'approved') {
            throw new InvalidArgumentException('يجب اعتماد التسوية أولاً قبل تنفيذ الصرف.');
        }

        if (trim($transferReference) === '') {
            throw new InvalidArgumentException('رقم المرجع البنكي للتحويل مطلوب.');
        }

        return DB::transaction(function () use ($settlement, $transferReference, $adminId, $proofPath, $notes) {
            $payout = DriverPayout::query()->create([
                'settlement_id' => $settlement->id,
                'captain_user_id' => $settlement->captain_user_id,
                'driver_type' => $settlement->driver_type,
                'amount_sar' => $settlement->net_payable_sar,
                'status' => 'paid',
                'transfer_reference' => $transferReference,
                'paid_at' => now(),
                'proof_path' => $proofPath,
                'approved_by_admin_id' => $settlement->approved_by_admin_id,
                'paid_by_admin_id' => $adminId,
                'notes' => $notes,
            ]);

            $settlement->update(['status' => 'paid']);

            $scope = $settlement->driver_type === Captain::TYPE_COMPANY
                ? 'driver_company'
                : 'driver_independent';

            if ((float) $payout->amount_sar > 0) {
                $this->ledger->post([
                    'idempotency_key' => 'payout:paid:'.$payout->id,
                    'category' => 'driver_payout',
                    'account_scope' => $scope,
                    'direction' => 'debit',
                    'amount_sar' => (float) $payout->amount_sar,
                    'captain_user_id' => $settlement->captain_user_id,
                    'reference_type' => 'driver_payout',
                    'reference_id' => $payout->id,
                    'description' => 'صرف مستحقات سائق ('.$payout->payout_number.') — مرجع '.$transferReference,
                    'created_by_admin_id' => $adminId,
                ]);
            }

            $this->audit->log(
                action: 'payout.execute',
                entityType: 'driver_payout',
                entityId: (string) $payout->id,
                after: ['settlement_id' => $settlement->id, 'amount_sar' => (string) $payout->amount_sar, 'transfer_reference' => $transferReference],
                reason: $notes,
                actorAdminId: $adminId,
            );

            return $payout;
        });
    }

    /**
     * Full Driver Financial Statement (كشف حساب السائق).
     *
     * @return array<string, mixed>
     */
    public function driverStatement(Captain $captain): array
    {
        $scope = $captain->isCompanyDriver() ? 'driver_company' : 'driver_independent';

        $rewards = (float) DriverReward::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('posting_status', 'posted')
            ->sum('amount_sar');

        $deductions = (float) DriverDeduction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('posting_status', 'posted')
            ->sum('amount_sar');

        $credits = (float) FinancialTransaction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('account_scope', $scope)
            ->where('direction', 'credit')
            ->sum('amount_sar');

        $payouts = (float) DriverPayout::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'paid')
            ->sum('amount_sar');

        $ledgerBalance = $this->ledger->driverLedgerBalance($captain);

        $transactions = FinancialTransaction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('account_scope', $scope)
            ->latest('id')
            ->limit(50)
            ->get();

        return [
            'driver_type' => $captain->driver_type ?: Captain::TYPE_INDEPENDENT,
            'total_rewards' => number_format($rewards, 2, '.', ''),
            'total_deductions' => number_format($deductions, 2, '.', ''),
            'total_dues' => number_format($credits, 2, '.', ''),
            'total_paid' => number_format($payouts, 2, '.', ''),
            'balance_sar' => $ledgerBalance,
            'transactions' => $transactions,
        ];
    }
}
