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
