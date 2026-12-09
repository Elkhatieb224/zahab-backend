<?php

namespace App\Services\Finance;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Wallets\WalletService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RefundService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly WalletService $wallets,
        private readonly AuditLogger $audit,
    ) {}

    public function request(
        Order $order,
        float $amountSar,
        string $reason,
        string $destination,
        int $adminId,
        ?Payment $payment = null,
    ): Refund {
        if ($amountSar <= 0) {
            throw new InvalidArgumentException('Refund amount must be positive.');
        }

        if (! in_array($destination, ['original_method', 'wallet'], true)) {
            throw new InvalidArgumentException('Invalid refund destination.');
        }

        $payment ??= Payment::query()
            ->where('order_id', $order->id)
            ->where('status', 'captured')
            ->latest('id')
            ->first();

        $maxRefundable = $payment
            ? (float) $payment->amount_sar
            : (float) $order->total_paid_sar;

        $alreadyRefunded = (float) Refund::query()
            ->where('order_id', $order->id)
            ->whereIn('status', ['pending', 'approved', 'processed'])
            ->sum('amount_sar');

        if (($alreadyRefunded + $amountSar) > ($maxRefundable + 0.001)) {
            throw new InvalidArgumentException('Refund amount exceeds captured payment.');
        }

        return DB::transaction(function () use ($order, $payment, $amountSar, $reason, $destination, $adminId) {
            $refund = Refund::query()->create([
                'payment_id' => $payment?->id,
                'order_id' => $order->id,
                'customer_user_id' => $order->customer_user_id,
                'amount_sar' => round($amountSar, 2),
                'reason' => $reason,
                'destination' => $destination,
                'status' => 'pending',
                'requested_by_admin_id' => $adminId,
            ]);

            $this->audit->log(
                action: 'refund.request',
                entityType: 'refund',
                entityId: (string) $refund->id,
                after: $refund->only(['order_id', 'amount_sar', 'destination', 'status']),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $refund;
        });
    }

    public function approveAndProcess(Refund $refund, int $adminId): Refund
    {
        if (! in_array($refund->status, ['pending', 'approved'], true)) {
            throw new InvalidArgumentException('Refund cannot be processed in current state.');
        }

        return DB::transaction(function () use ($refund, $adminId) {
            $customer = User::query()->findOrFail($refund->customer_user_id);

            if ($refund->destination === 'wallet') {
                $this->wallets->adjust(
                    $customer,
                    'credit',
                    (float) $refund->amount_sar,
                    'استرداد مبلغ لطلب #'.($refund->order?->public_id ?? $refund->order_id),
                    $adminId,
                    $refund->reason,
                );
            }

            $refund->update([
                'status' => 'processed',
                'approved_by_admin_id' => $adminId,
                'provider_ref' => 'RFD-'.$refund->public_id,
                'processed_at' => now(),
            ]);

            $this->ledger->post([
                'idempotency_key' => 'refund:process:'.$refund->id,
                'category' => 'refund',
                'account_scope' => 'platform',
                'direction' => 'debit',
                'amount_sar' => (float) $refund->amount_sar,
                'order_id' => $refund->order_id,
                'user_id' => $refund->customer_user_id,
                'reference_type' => 'refund',
                'reference_id' => $refund->id,
                'description' => 'استرداد مالي للعميل: '.$refund->reason,
                'created_by_admin_id' => $adminId,
            ]);

            if ($refund->order) {
                $totalRefunded = (float) Refund::query()
                    ->where('order_id', $refund->order_id)
                    ->where('status', 'processed')
                    ->sum('amount_sar');
                $paid = (float) $refund->order->total_paid_sar;
                $refund->order->update([
                    'payment_status' => ($paid > 0 && $totalRefunded >= $paid) ? 'refunded' : 'partially_refunded',
                ]);
            }

            $this->audit->log(
                action: 'refund.process',
                entityType: 'refund',
                entityId: (string) $refund->id,
                after: ['status' => 'processed', 'amount_sar' => (string) $refund->amount_sar, 'destination' => $refund->destination],
                reason: $refund->reason,
                actorAdminId: $adminId,
            );

            return $refund->refresh();
        });
    }

    public function reject(Refund $refund, string $reason, int $adminId): Refund
    {
        if ($refund->status !== 'pending') {
            throw new InvalidArgumentException('Only pending refunds can be rejected.');
        }

        $refund->update([
            'status' => 'rejected',
            'approved_by_admin_id' => $adminId,
        ]);

        $this->audit->log(
            action: 'refund.reject',
            entityType: 'refund',
            entityId: (string) $refund->id,
            after: ['status' => 'rejected'],
            reason: $reason,
            actorAdminId: $adminId,
        );

        return $refund->refresh();
    }
}
