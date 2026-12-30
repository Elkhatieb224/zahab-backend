<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use App\Services\Audit\AuditLogger;
use App\Services\Finance\LedgerService;
use App\Services\Pricing\TaxService;
use App\Services\Wallets\WalletService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PaymentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerService $ledger,
        private readonly WalletService $wallets,
        private readonly TaxService $tax,
    ) {}

    public function stubCapture(User $customer, Order $order, string $method, ?string $idempotencyKey = null): Payment
    {
        if ($customer->id !== $order->customer_user_id) {
            throw new InvalidArgumentException('Order does not belong to customer');
        }

        if (! in_array($method, ['applePay', 'mada', 'card', 'wallet'], true)) {
            throw new InvalidArgumentException('Unsupported payment method');
        }

        if ($idempotencyKey) {
            $existing = Payment::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->customer_user_id !== (int) $customer->id || (int) $existing->order_id !== (int) $order->id) {
                    throw new InvalidArgumentException('Idempotency key already used');
                }

                return $existing;
            }
        }

        if ($order->status === 'cancelled') {
            throw new InvalidArgumentException('Cannot pay a cancelled order');
        }

        $order = $this->tax->sync($order);
        $deliveryFee = (float) ($order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0));
        $purchases = (float) ($order->purchases_amount_sar ?? 0);
        $tax = (float) ($order->tax_sar ?? 0);
        $discount = (float) ($order->discount_sar ?? 0);
        $extraPlaces = app(\App\Services\Pricing\ExtraPlaceFee::class)->forOrder($order);
        $operational = app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($order);

        if ($order->price_sar === null && $deliveryFee <= 0 && $purchases <= 0) {
            throw new InvalidArgumentException('Order has no price yet');
        }

        $totalCapture = round(max(0, $deliveryFee + $extraPlaces + $operational + $purchases + $tax - $discount), 2);
        if ($totalCapture <= 0) {
            $totalCapture = round((float) $order->price_sar, 2);
        }

        $alreadyCaptured = Payment::query()
            ->where('order_id', $order->id)
            ->where('purpose', 'order')
            ->where('status', 'captured')
            ->exists();

        if ($alreadyCaptured) {
            return $this->capturedPayment($order);
        }

        return DB::transaction(function () use ($customer, $order, $method, $totalCapture, $purchases, $deliveryFee, $idempotencyKey) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $alreadyCaptured = Payment::query()
                ->where('order_id', $locked->id)
                ->where('purpose', 'order')
                ->where('status', 'captured')
                ->exists();
            if ($alreadyCaptured) {
                return $this->capturedPayment($locked);
            }
            $order = $locked;

            $payment = Payment::query()->create([
                'customer_user_id' => $customer->id,
                'order_id' => $order->id,
                'purpose' => 'order',
                'method' => $method,
                'amount_sar' => $totalCapture,
                'status' => 'pending',
                'provider' => 'stub',
                'provider_ref' => null,
                'idempotency_key' => $idempotencyKey,
            ]);

            $payment->fill([
                'status' => 'captured',
                'provider' => 'stub',
                'provider_ref' => 'stub_'.$payment->public_id,
            ])->save();

            if ($method === 'wallet') {
                $this->debitWallet($customer, $order, $payment, $totalCapture);
            }

            $order->fill([
                'delivery_fee_sar' => $deliveryFee,
                'total_paid_sar' => $totalCapture,
                'payment_status' => 'captured',
                'payment_method' => $method,
                'reconciliation_status' => $purchases > 0 ? 'matched' : $order->reconciliation_status,
                'reconciliation_diff_sar' => 0,
            ])->save();

            // Immutable ledger: record total electronic payment and strictly separate purchases pass-through
            $this->ledger->post([
                'idempotency_key' => "payment:{$payment->id}:electronic_payment",
                'category' => 'electronic_payment',
                'account_scope' => 'platform',
                'direction' => 'credit',
                'amount_sar' => $totalCapture,
                'order_id' => $order->id,
                'user_id' => $customer->id,
                'reference_type' => 'payment',
                'reference_id' => $payment->id,
                'description' => 'دفع إلكتروني للطلب #'.$order->public_id.' ('.$method.')',
                'meta_json' => [
                    'purchases_amount_sar' => $purchases,
                    'delivery_fee_sar' => $deliveryFee,
                    'extra_places_fee_sar' => app(\App\Services\Pricing\ExtraPlaceFee::class)->forOrder($order),
                    'operational_fee_sar' => app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($order),
                    'discount_sar' => (float) $order->discount_sar,
                    'tax_sar' => (float) $order->tax_sar,
                ],
            ]);

            if ($purchases > 0) {
                $this->ledger->post([
                    'idempotency_key' => "payment:{$payment->id}:purchases_pass_through",
                    'category' => 'purchases_pass_through',
                    'account_scope' => 'purchases_escrow',
                    'direction' => 'credit',
                    'amount_sar' => $purchases,
                    'order_id' => $order->id,
                    'user_id' => $customer->id,
                    'reference_type' => 'payment',
                    'reference_id' => $payment->id,
                    'description' => 'قيمة مشتريات العميل (عهدة غير محسوبة كإيراد) #'.$order->public_id,
                ]);
            }

            $this->audit->log(
                action: 'payment.stub_capture',
                entityType: 'payment',
                entityId: (string) $payment->id,
                after: [
                    'previous_status' => 'pending',
                    'status' => 'captured',
                    'amount_sar' => $totalCapture,
                    'purchases_amount_sar' => $purchases,
                    'delivery_fee_sar' => $deliveryFee,
                    'provider' => 'stub',
                    'production_gateway' => false,
                ],
            );

            return $payment->refresh();
        });
    }

    private function capturedPayment(Order $order): Payment
    {
        return Payment::query()
            ->where('order_id', $order->id)
            ->where('purpose', 'order')
            ->where('status', 'captured')
            ->latest('id')
            ->firstOrFail();
    }

    private function debitWallet(User $customer, Order $order, Payment $payment, float $amount): void
    {
        $this->wallets->ensureAccount($customer);
        $account = WalletAccount::query()
            ->where('customer_user_id', $customer->id)
            ->lockForUpdate()
            ->firstOrFail();

        $balance = (float) $account->balance_sar;
        if ($balance < $amount) {
            throw new InvalidArgumentException('رصيد المحفظة غير كافٍ');
        }

        $next = round($balance - $amount, 2);
        $account->update(['balance_sar' => $next]);

        $tx = WalletTransaction::query()->create([
            'customer_user_id' => $customer->id,
            'type' => 'debit',
            'amount_sar' => $amount,
            'title' => 'دفع الطلب',
            'subtitle' => 'طلب #'.strtoupper(substr((string) $order->public_id, -6)),
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'created_at' => now(),
        ]);

        $this->ledger->post([
            'idempotency_key' => 'wallet_tx:'.$tx->id,
            'category' => 'wallet_debit',
            'account_scope' => 'customer_wallet',
            'direction' => 'debit',
            'amount_sar' => $amount,
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'reference_type' => 'wallet_transaction',
            'reference_id' => $tx->id,
            'description' => 'دفع الطلب من المحفظة #'.$order->public_id,
        ]);
    }
}
