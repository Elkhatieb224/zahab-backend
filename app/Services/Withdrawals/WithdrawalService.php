<?php

namespace App\Services\Withdrawals;

use App\Models\BankAccount;
use App\Models\Captain;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\EarningEntry;
use App\Models\Setting;
use App\Models\Withdrawal;
use App\Services\Audit\AuditLogger;
use App\Services\Earnings\EarningService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WithdrawalService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EarningService $earnings,
    ) {}

    public function request(Captain $captain, BankAccount $bank, float $amount): Withdrawal
    {
        if ($bank->captain_user_id !== $captain->user_id) {
            throw new InvalidArgumentException('Bank account mismatch');
        }

        if ($bank->status !== 'verified') {
            throw new InvalidArgumentException('Bank must be verified before withdrawal (OQ-KYC-01)');
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('Invalid amount');
        }

        $minSar = (float) Setting::getValue('min_withdrawal_sar', '0');
        if ($minSar > 0 && $amount < $minSar) {
            throw new InvalidArgumentException(sprintf('الحد الأدنى للسحب هو %.2f ر.س', $minSar));
        }

        return DB::transaction(function () use ($captain, $bank, $amount) {
            Captain::query()->where('user_id', $captain->user_id)->lockForUpdate()->first();

            $requested = number_format($amount, 2, '.', '');
            if (bccomp($requested, $this->availableSar($captain->user_id), 2) === 1) {
                throw new InvalidArgumentException('Amount exceeds available earnings');
            }

            return Withdrawal::query()->create([
                'captain_user_id' => $captain->user_id,
                'bank_account_id' => $bank->id,
                'amount_sar' => $amount,
                'status' => 'requested',
            ]);
        });
    }

    public function decide(Withdrawal $withdrawal, string $decision, int $adminId, ?string $reason = null): Withdrawal
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException('Invalid decision');
        }

        if ($withdrawal->status !== 'requested') {
            throw new InvalidArgumentException('Withdrawal not pending decision');
        }

        return DB::transaction(function () use ($withdrawal, $decision, $adminId, $reason) {
            $withdrawal->fill([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'decided_by' => $adminId,
                'decided_at' => now(),
            ])->save();

            $this->audit->log(
                action: 'withdrawal.'.$decision,
                entityType: 'withdrawal',
                entityId: (string) $withdrawal->id,
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $withdrawal->refresh();
        });
    }

    public function markPaid(Withdrawal $withdrawal, string $bankReference, int $adminId): Withdrawal
    {
        if ($withdrawal->status !== 'approved') {
            throw new InvalidArgumentException('Withdrawal must be approved first');
        }

        if ($bankReference === '') {
            throw new InvalidArgumentException('bank_reference required');
        }

        $withdrawal->loadMissing('bankAccount');
        if ($withdrawal->bankAccount === null || $withdrawal->bankAccount->status !== 'verified') {
            throw new InvalidArgumentException('Verified bank account is required to mark paid');
        }

        return DB::transaction(function () use ($withdrawal, $bankReference, $adminId) {
            $withdrawal->fill([
                'status' => 'paid',
                'bank_reference' => $bankReference,
                'paid_by' => $adminId,
                'paid_at' => now(),
            ])->save();

            $this->audit->log(
                action: 'withdrawal.mark_paid',
                entityType: 'withdrawal',
                entityId: (string) $withdrawal->id,
                after: ['bank_reference' => $bankReference],
                actorAdminId: $adminId,
            );

            return $withdrawal->refresh();
        });
    }

    public function availableSar(int $captainUserId): string
    {
        $this->earnings->settleMissingPurchaseReimbursements($captainUserId);

        $earned = EarningEntry::query()
            ->where('captain_user_id', $captainUserId)
            ->where('status', 'available')
            ->sum('net_sar');

        $rewards = DriverReward::query()
            ->where('captain_user_id', $captainUserId)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->sum('amount_sar');

        $deductions = DriverDeduction::query()
            ->where('captain_user_id', $captainUserId)
            ->where('approval_status', 'approved')
            ->where('posting_status', 'posted')
            ->sum('amount_sar');

        $reserved = Withdrawal::query()
            ->where('captain_user_id', $captainUserId)
            ->whereIn('status', ['requested', 'approved', 'paid'])
            ->sum('amount_sar');

        $available = bcsub(
            bcadd(
                number_format((float) $earned, 2, '.', ''),
                number_format((float) $rewards, 2, '.', ''),
                2,
            ),
            bcadd(
                number_format((float) $deductions, 2, '.', ''),
                number_format((float) $reserved, 2, '.', ''),
                2,
            ),
            2,
        );

        return bccomp($available, '0', 2) < 0 ? '0.00' : $available;
    }
}
