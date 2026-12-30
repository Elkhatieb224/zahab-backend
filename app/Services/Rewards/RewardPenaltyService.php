<?php

namespace App\Services\Rewards;

use App\Models\Captain;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\RewardRule;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\LedgerService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Unified Rewards & Penalties Engine for ALL drivers (Company & Independent).
 * Strict controls:
 * - Never mutates original financial entries.
 * - Every approved reward/deduction posts an immutable FinancialTransaction.
 * - Duplicate prevention via idempotency_key.
 * - Cancellation is ONLY via documented reversal entry (never hard delete).
 */
class RewardPenaltyService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $captainUserIds
     * @return Collection<int, DriverReward>
     */
    public function createRewards(array $data, array $captainUserIds, int $adminId, bool $autoApprove = false): Collection
    {
        $captains = Captain::query()->whereIn('user_id', $captainUserIds)->get();
        if ($captains->isEmpty()) {
            throw new InvalidArgumentException('No target drivers found.');
        }

        return DB::transaction(function () use ($data, $captains, $adminId, $autoApprove) {
            $created = collect();

            foreach ($captains as $captain) {
                $idempotency = ! empty($data['idempotency_key'])
                    ? $data['idempotency_key'].':'.$captain->user_id
                    : null;

                if ($idempotency && DriverReward::query()->where('idempotency_key', $idempotency)->exists()) {
                    continue;
                }

                $amount = round((float) $data['amount_sar'], 2);
                if ($amount <= 0) {
                    throw new InvalidArgumentException('Reward amount must be positive.');
                }

                $reward = DriverReward::query()->create([
                    'idempotency_key' => $idempotency,
                    'captain_user_id' => $captain->user_id,
                    'driver_type_snapshot' => $captain->driver_type ?: Captain::TYPE_INDEPENDENT,
                    'category' => (string) ($data['category'] ?? 'manual'),
                    'calc_type' => (string) ($data['calc_type'] ?? 'fixed'),
                    'amount_sar' => $amount,
                    'percentage' => $data['percentage'] ?? null,
                    'reason' => (string) $data['reason'],
                    'due_date' => $data['due_date'] ?? now()->toDateString(),
                    'attachment_path' => $data['attachment_path'] ?? null,
                    'reward_rule_id' => $data['reward_rule_id'] ?? null,
                    'approval_status' => 'pending',
                    'posting_status' => 'unposted',
                    'created_by_admin_id' => $adminId,
                ]);

                $this->audit->log(
                    action: 'reward.create',
                    entityType: 'driver_reward',
                    entityId: (string) $reward->id,
                    after: $reward->only(['reference_code', 'captain_user_id', 'driver_type_snapshot', 'amount_sar', 'category', 'approval_status']),
                    reason: $reward->reason,
                    actorAdminId: $adminId,
                );

                if ($autoApprove) {
                    $reward = $this->approveReward($reward, $adminId);
                }

                $created->push($reward);
            }

            return $created;
        });
    }

    public function approveReward(DriverReward $reward, int $adminId): DriverReward
    {
        if ($reward->approval_status !== 'pending') {
            throw new InvalidArgumentException('Reward is not pending approval.');
        }

        return DB::transaction(function () use ($reward, $adminId) {
            $scope = $reward->driver_type_snapshot === Captain::TYPE_COMPANY
                ? 'driver_company'
                : 'driver_independent';

            $tx = $this->ledger->post([
                'idempotency_key' => 'reward:post:'.$reward->id,
                'category' => 'driver_reward',
                'account_scope' => $scope,
                'direction' => 'credit',
                'amount_sar' => (float) $reward->amount_sar,
                'captain_user_id' => $reward->captain_user_id,
                'reference_type' => 'driver_reward',
                'reference_id' => $reward->id,
                'description' => 'مكافأة سائق ('.$reward->category.'): '.$reward->reason,
                'created_by_admin_id' => $adminId,
            ]);

            $reward->update([
                'approval_status' => 'approved',
                'posting_status' => 'posted',
                'financial_transaction_id' => $tx->id,
                'approved_by_admin_id' => $adminId,
                'approved_at' => now(),
            ]);

            $this->audit->log(
                action: 'reward.approve',
                entityType: 'driver_reward',
                entityId: (string) $reward->id,
                after: ['approval_status' => 'approved', 'posting_status' => 'posted', 'financial_transaction_id' => $tx->id],
                reason: $reward->reason,
                actorAdminId: $adminId,
            );

            return $reward->refresh();
        });
    }

    public function rejectReward(DriverReward $reward, string $reason, int $adminId): DriverReward
    {
        if ($reward->approval_status !== 'pending') {
            throw new InvalidArgumentException('Only pending rewards can be rejected.');
        }

        $reward->update([
            'approval_status' => 'rejected',
            'approved_by_admin_id' => $adminId,
            'approved_at' => now(),
            'reversal_reason' => $reason,
        ]);

        $this->audit->log(
            action: 'reward.reject',
            entityType: 'driver_reward',
            entityId: (string) $reward->id,
            after: ['approval_status' => 'rejected'],
            reason: $reason,
            actorAdminId: $adminId,
        );

        return $reward->refresh();
    }

    public function reverseReward(DriverReward $reward, string $reason, int $adminId): DriverReward
    {
        if ($reward->posting_status !== 'posted' || ! $reward->ledgerEntry) {
            throw new InvalidArgumentException('Only posted rewards can be reversed.');
        }

        return DB::transaction(function () use ($reward, $reason, $adminId) {
            $reversalTx = $this->ledger->reverse($reward->ledgerEntry, $reason, $adminId);

            $reward->update([
                'approval_status' => 'reversed',
                'posting_status' => 'reversed',
                'reversed_by_admin_id' => $adminId,
                'reversal_reason' => $reason,
                'reversed_at' => now(),
            ]);

            $this->audit->log(
                action: 'reward.reverse',
                entityType: 'driver_reward',
                entityId: (string) $reward->id,
                after: ['posting_status' => 'reversed', 'reversal_tx_id' => $reversalTx->id],
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $reward->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $captainUserIds
     * @return Collection<int, DriverDeduction>
     */
    public function createDeductions(array $data, array $captainUserIds, int $adminId, bool $autoApprove = false): Collection
    {
        $captains = Captain::query()->whereIn('user_id', $captainUserIds)->get();
        if ($captains->isEmpty()) {
            throw new InvalidArgumentException('No target drivers found.');
        }

        return DB::transaction(function () use ($data, $captains, $adminId, $autoApprove) {
            $created = collect();

            foreach ($captains as $captain) {
                $idempotency = ! empty($data['idempotency_key'])
                    ? $data['idempotency_key'].':'.$captain->user_id
                    : null;

                if ($idempotency && DriverDeduction::query()->where('idempotency_key', $idempotency)->exists()) {
                    continue;
                }

                $amount = round((float) $data['amount_sar'], 2);
                if ($amount <= 0) {
                    throw new InvalidArgumentException('Deduction amount must be positive.');
                }

                $deduction = DriverDeduction::query()->create([
                    'idempotency_key' => $idempotency,
                    'captain_user_id' => $captain->user_id,
                    'order_id' => $data['order_id'] ?? null,
                    'driver_type_snapshot' => $captain->driver_type ?: Captain::TYPE_INDEPENDENT,
                    'category' => (string) ($data['category'] ?? 'ops_violation'),
                    'calc_type' => (string) ($data['calc_type'] ?? 'fixed'),
                    'amount_sar' => $amount,
                    'percentage' => $data['percentage'] ?? null,
                    'reason' => (string) $data['reason'],
                    'due_date' => $data['due_date'] ?? now()->toDateString(),
                    'attachment_path' => $data['attachment_path'] ?? null,
                    'approval_status' => 'pending',
                    'posting_status' => 'unposted',
                    'created_by_admin_id' => $adminId,
                ]);

                $this->audit->log(
                    action: 'deduction.create',
                    entityType: 'driver_deduction',
                    entityId: (string) $deduction->id,
                    after: $deduction->only(['reference_code', 'captain_user_id', 'driver_type_snapshot', 'amount_sar', 'category', 'approval_status']),
                    reason: $deduction->reason,
                    actorAdminId: $adminId,
                );

                if ($autoApprove) {
                    $deduction = $this->approveDeduction($deduction, $adminId);
                }

                $created->push($deduction);
            }

            return $created;
        });
    }

    public function approveDeduction(DriverDeduction $deduction, int $adminId): DriverDeduction
    {
        if ($deduction->approval_status !== 'pending') {
            throw new InvalidArgumentException('Deduction is not pending approval.');
        }

        return DB::transaction(function () use ($deduction, $adminId) {
            $scope = $deduction->driver_type_snapshot === Captain::TYPE_COMPANY
                ? 'driver_company'
                : 'driver_independent';

            $tx = $this->ledger->post([
                'idempotency_key' => 'deduction:post:'.$deduction->id,
                'category' => 'driver_deduction',
                'account_scope' => $scope,
                'direction' => 'debit',
                'amount_sar' => (float) $deduction->amount_sar,
                'captain_user_id' => $deduction->captain_user_id,
                'reference_type' => 'driver_deduction',
                'reference_id' => $deduction->id,
                'description' => 'خصم مالي على سائق ('.$deduction->category.'): '.$deduction->reason,
                'created_by_admin_id' => $adminId,
            ]);

            $deduction->update([
                'approval_status' => 'approved',
                'posting_status' => 'posted',
                'financial_transaction_id' => $tx->id,
                'approved_by_admin_id' => $adminId,
                'approved_at' => now(),
            ]);

            $this->audit->log(
                action: 'deduction.approve',
                entityType: 'driver_deduction',
                entityId: (string) $deduction->id,
                after: ['approval_status' => 'approved', 'posting_status' => 'posted', 'financial_transaction_id' => $tx->id],
                reason: $deduction->reason,
                actorAdminId: $adminId,
            );

            return $deduction->refresh();
        });
    }

    public function reverseDeduction(DriverDeduction $deduction, string $reason, int $adminId): DriverDeduction
    {
        if ($deduction->posting_status !== 'posted' || ! $deduction->ledgerEntry) {
            throw new InvalidArgumentException('Only posted deductions can be reversed.');
        }

        return DB::transaction(function () use ($deduction, $reason, $adminId) {
            $reversalTx = $this->ledger->reverse($deduction->ledgerEntry, $reason, $adminId);

            $deduction->update([
                'approval_status' => 'reversed',
                'posting_status' => 'reversed',
                'reversed_by_admin_id' => $adminId,
                'reversal_reason' => $reason,
                'reversed_at' => now(),
            ]);

            $this->audit->log(
                action: 'deduction.reverse',
                entityType: 'driver_deduction',
                entityId: (string) $deduction->id,
                after: ['posting_status' => 'reversed', 'reversal_tx_id' => $reversalTx->id],
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $deduction->refresh();
        });
    }

    /**
     * Evaluate an automatic RewardRule and generate PENDING rewards for review/approval before posting.
     */
    public function runRule(RewardRule $rule, int $adminId, string $periodKey): int
    {
        if (! $rule->is_active) {
            return 0;
        }

        $query = Captain::query()->where('kyc_status', 'approved');
        if ($rule->target_driver_type !== 'all') {
            $query->where('driver_type', $rule->target_driver_type);
        }

        $conditions = $rule->conditions_json ?? [];
        if ($rule->trigger_type === 'orders_count' && isset($conditions['min_trips'])) {
            $query->where('trips_count', '>=', (int) $conditions['min_trips']);
        }
        if ($rule->trigger_type === 'rating_threshold' && isset($conditions['min_rating'])) {
            $query->where('rating_avg', '>=', (float) $conditions['min_rating']);
        }

        $ids = $query->pluck('user_id')->all();
        if ($ids === []) {
            return 0;
        }

        $created = $this->createRewards([
            'idempotency_key' => "rule:{$rule->id}:{$periodKey}",
            'category' => $rule->trigger_type,
            'calc_type' => 'fixed',
            'amount_sar' => (float) $rule->reward_amount_sar,
            'reason' => 'قاعدة مكافأة تلقائية: '.$rule->name_ar,
            'reward_rule_id' => $rule->id,
        ], $ids, $adminId, autoApprove: ! $rule->requires_approval);

        return $created->count();
    }
}
