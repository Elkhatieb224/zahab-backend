<?php

namespace App\Services\Wallets;

use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\LedgerService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WalletService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerService $ledger,
    ) {}

    public function ensureAccount(User $customer): WalletAccount
    {
        return WalletAccount::query()->firstOrCreate(
            ['customer_user_id' => $customer->id],
            ['balance_sar' => 0]
        );
    }

    /**
     * Seeded balances were stored without a ledger row. Record that opening amount once.
     */
    public function recordOpeningBalance(User $customer): void
    {
        DB::transaction(function () use ($customer) {
            $this->ensureAccount($customer);
            $account = WalletAccount::query()
                ->where('customer_user_id', $customer->id)
                ->lockForUpdate()
                ->firstOrFail();
            $balance = (float) $account->balance_sar;
            if ($balance <= 0) {
                return;
            }
            $hasRows = WalletTransaction::query()->where('customer_user_id', $customer->id)->exists();
            if ($hasRows) {
                return;
            }

            WalletTransaction::query()->create([
                'customer_user_id' => $customer->id,
                'type' => 'credit',
                'amount_sar' => $balance,
                'title' => 'رصيد افتتاحي',
                'subtitle' => 'الرصيد المسجّل في المحفظة',
                'created_at' => $account->created_at ?? now(),
            ]);
        });
    }

    public function topUp(User $customer, float $amount, string $method): WalletAccount
    {
        if (! in_array($method, ['applePay', 'mada', 'card'], true)) {
            throw new InvalidArgumentException('Unsupported payment method');
        }
        if ($amount < 10 || $amount > 2000) {
            throw new InvalidArgumentException('مبلغ الشحن يجب أن يكون بين 10 و 2000 ر.س');
        }

        return DB::transaction(function () use ($customer, $amount, $method) {
            $this->ensureAccount($customer);
            $account = WalletAccount::query()->where('customer_user_id', $customer->id)->lockForUpdate()->firstOrFail();
            $balance = (float) $account->balance_sar;
            $next = round($balance + $amount, 2);

            $payment = \App\Models\Payment::query()->create([
                'customer_user_id' => $customer->id,
                'purpose' => 'wallet_topup',
                'method' => $method,
                'amount_sar' => $amount,
                'status' => 'captured',
                'provider' => 'stub',
                'provider_ref' => 'stub_topup',
            ]);

            $tx = WalletTransaction::query()->create([
                'customer_user_id' => $customer->id,
                'type' => 'credit',
                'amount_sar' => $amount,
                'title' => 'شحن رصيد',
                'subtitle' => $this->methodLabel($method),
                'payment_id' => $payment->id,
                'created_at' => now(),
            ]);

            $account->update(['balance_sar' => $next]);

            $this->ledger->post([
                'idempotency_key' => 'wallet_tx:'.$tx->id,
                'category' => 'wallet_credit',
                'account_scope' => 'customer_wallet',
                'direction' => 'credit',
                'amount_sar' => $amount,
                'user_id' => $customer->id,
                'reference_type' => 'wallet_transaction',
                'reference_id' => $tx->id,
                'description' => 'شحن رصيد المحفظة',
            ]);

            return $account->refresh();
        });
    }

    public function methodLabel(string $method): string
    {
        return match ($method) {
            'applePay' => 'Apple Pay',
            'mada' => 'مدى',
            'card' => 'بطاقة',
            'wallet' => 'المحفظة',
            default => $method,
        };
    }

    public function adjust(User $customer, string $type, float $amount, string $title, int $adminId, ?string $subtitle = null): WalletAccount
    {
        if (! in_array($type, ['credit', 'debit'], true)) {
            throw new InvalidArgumentException('Invalid wallet type');
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be positive');
        }

        return DB::transaction(function () use ($customer, $type, $amount, $title, $subtitle, $adminId) {
            $account = WalletAccount::query()->where('customer_user_id', $customer->id)->lockForUpdate()->first()
                ?? $this->ensureAccount($customer);

            $balance = (float) $account->balance_sar;
            $next = $type === 'credit' ? $balance + $amount : $balance - $amount;
            if ($next < 0) {
                throw new InvalidArgumentException('Insufficient wallet balance');
            }

            $tx = WalletTransaction::query()->create([
                'customer_user_id' => $customer->id,
                'type' => $type,
                'amount_sar' => $amount,
                'title' => $title,
                'subtitle' => $subtitle,
                'created_at' => now(),
            ]);

            $account->update(['balance_sar' => $next]);

            $this->ledger->post([
                'idempotency_key' => 'wallet_tx:'.$tx->id,
                'category' => $type === 'credit' ? 'wallet_credit' : 'wallet_debit',
                'account_scope' => 'customer_wallet',
                'direction' => $type,
                'amount_sar' => $amount,
                'user_id' => $customer->id,
                'reference_type' => 'wallet_transaction',
                'reference_id' => $tx->id,
                'description' => $title.($subtitle ? ' — '.$subtitle : ''),
                'created_by_admin_id' => $adminId,
            ]);

            $this->audit->log(
                action: 'wallet.adjust',
                entityType: 'wallet_account',
                entityId: (string) $customer->id,
                before: ['balance_sar' => number_format($balance, 2, '.', '')],
                after: ['type' => $type, 'amount_sar' => $amount, 'balance_sar' => number_format($next, 2, '.', '')],
                reason: $subtitle,
                actorAdminId: $adminId,
            );

            return $account->refresh();
        });
    }
}
