<?php

namespace App\Services\Finance;

use App\Models\Captain;
use App\Models\FinancialTransaction;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Central immutable financial ledger service.
 * Enforces accounting separation between:
 * 1. Customer purchases (purchases_escrow — pass-through, NEVER platform revenue)
 * 2. Delivery fees & platform commissions (platform)
 * 3. Independent driver dues (driver_independent)
 * 4. Company driver compensation (driver_company)
 * 5. Customer wallet balances (customer_wallet)
 */
class LedgerService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function post(array $attributes): FinancialTransaction
    {
        $amount = round((float) ($attributes['amount_sar'] ?? 0), 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Ledger transaction amount must be positive.');
        }

        $direction = (string) ($attributes['direction'] ?? '');
        if (! in_array($direction, ['credit', 'debit'], true)) {
            throw new InvalidArgumentException('Ledger direction must be credit or debit.');
        }

        $idempotencyKey = $attributes['idempotency_key'] ?? null;
        if ($idempotencyKey) {
            $existing = FinancialTransaction::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($attributes, $amount, $direction, $idempotencyKey) {
            return FinancialTransaction::query()->create([
                'idempotency_key' => $idempotencyKey,
                'category' => (string) $attributes['category'],
                'account_scope' => (string) $attributes['account_scope'],
                'direction' => $direction,
                'amount_sar' => $amount,
                'currency' => (string) ($attributes['currency'] ?? 'SAR'),
                'order_id' => $attributes['order_id'] ?? null,
                'user_id' => $attributes['user_id'] ?? null,
                'captain_user_id' => $attributes['captain_user_id'] ?? null,
                'reference_type' => $attributes['reference_type'] ?? null,
                'reference_id' => $attributes['reference_id'] ?? null,
                'reversed_transaction_id' => $attributes['reversed_transaction_id'] ?? null,
                'description' => (string) ($attributes['description'] ?? $attributes['category']),
                'meta_json' => $attributes['meta_json'] ?? null,
                'created_by_admin_id' => $attributes['created_by_admin_id'] ?? null,
                'posted_at' => $attributes['posted_at'] ?? now(),
                'created_at' => now(),
            ]);
        });
    }

    public function reverse(FinancialTransaction $original, string $reason, int $adminId): FinancialTransaction
    {
        $alreadyReversed = FinancialTransaction::query()
            ->where('reversed_transaction_id', $original->id)
            ->exists();

        if ($alreadyReversed) {
            throw new InvalidArgumentException('Financial transaction has already been reversed.');
        }

        return DB::transaction(function () use ($original, $reason, $adminId) {
            $reversal = $this->post([
                'idempotency_key' => 'reversal:'.$original->id,
                'category' => 'reversal',
                'account_scope' => $original->account_scope,
                'direction' => $original->direction === 'credit' ? 'debit' : 'credit',
                'amount_sar' => (float) $original->amount_sar,
                'currency' => $original->currency,
                'order_id' => $original->order_id,
                'user_id' => $original->user_id,
                'captain_user_id' => $original->captain_user_id,
                'reference_type' => $original->reference_type,
                'reference_id' => $original->reference_id,
                'reversed_transaction_id' => $original->id,
                'description' => 'قيد عكسي لـ '.$original->reference_code.': '.$reason,
                'meta_json' => ['original_category' => $original->category, 'reason' => $reason],
                'created_by_admin_id' => $adminId,
            ]);

            $this->audit->log(
                action: 'finance.ledger.reverse',
                entityType: 'financial_transaction',
                entityId: (string) $original->id,
                before: ['reference_code' => $original->reference_code, 'amount_sar' => (string) $original->amount_sar],
                after: ['reversal_id' => $reversal->id, 'reversal_code' => $reversal->reference_code],
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $reversal;
        });
    }

    /**
     * Compute net driver financial balance from immutable ledger (credits - debits).
     */
    public function driverLedgerBalance(Captain $captain): string
    {
        $scope = $captain->isCompanyDriver() ? 'driver_company' : 'driver_independent';

        $credits = (float) FinancialTransaction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('account_scope', $scope)
            ->where('direction', 'credit')
            ->sum('amount_sar');

        $debits = (float) FinancialTransaction::query()
            ->where('captain_user_id', $captain->user_id)
            ->where('account_scope', $scope)
            ->where('direction', 'debit')
            ->sum('amount_sar');

        return number_format($credits - $debits, 2, '.', '');
    }

    /**
     * @return array<string, string>
     */
    public function platformSummary(?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): array
    {
        $base = fn () => FinancialTransaction::query()
            ->when($from, fn ($q) => $q->where('posted_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('posted_at', '<=', $to));

        $sum = fn (string $category, ?string $direction = null): float => (float) $base()
            ->where('category', $category)
            ->when($direction, fn ($q) => $q->where('direction', $direction))
            ->sum('amount_sar');

        $electronicPayments = $sum('electronic_payment', 'credit');
        $purchasesPassThrough = $sum('purchases_pass_through', 'credit');
        $deliveryFees = $sum('delivery_fee', 'credit');
        $platformCommissions = $sum('platform_commission', 'credit');
        $subscriptionRevenue = $sum('subscription_fee', 'credit');
        $independentDues = $sum('independent_driver_earning', 'credit');
        $companyCompensation = $sum('company_driver_compensation', 'credit');
        $rewards = $sum('driver_reward', 'credit');
        $deductions = $sum('driver_deduction', 'debit');
        $refunds = $sum('refund', 'debit');
        $payouts = $sum('driver_payout', 'debit');
        $expenses = $sum('operational_expense', 'debit');

        // Accounting rule: purchasesPassThrough is NEVER counted as platform revenue.
        $platformRevenue = $platformCommissions + $subscriptionRevenue;
        $netResult = $platformRevenue + $deductions - $rewards - $expenses - $refunds;

        return [
            'electronic_payments' => number_format($electronicPayments, 2, '.', ''),
            'purchases_pass_through' => number_format($purchasesPassThrough, 2, '.', ''),
            'delivery_fees' => number_format($deliveryFees, 2, '.', ''),
            'platform_commissions' => number_format($platformCommissions, 2, '.', ''),
            'subscription_revenue' => number_format($subscriptionRevenue, 2, '.', ''),
            'platform_revenue' => number_format($platformRevenue, 2, '.', ''),
            'independent_driver_dues' => number_format($independentDues, 2, '.', ''),
            'company_driver_compensation' => number_format($companyCompensation, 2, '.', ''),
            'rewards' => number_format($rewards, 2, '.', ''),
            'deductions' => number_format($deductions, 2, '.', ''),
            'refunds' => number_format($refunds, 2, '.', ''),
            'driver_payouts' => number_format($payouts, 2, '.', ''),
            'operational_expenses' => number_format($expenses, 2, '.', ''),
            'net_platform_result' => number_format($netResult, 2, '.', ''),
        ];
    }
}
