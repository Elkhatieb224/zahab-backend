<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\WalletTransaction;
use App\Services\Wallets\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerWalletController extends Controller
{
    use ApiResponses;

    public function show(Request $request, WalletService $wallets): JsonResponse
    {
        $user = $request->user();
        if ($user->actor_type !== 'customer') {
            return $this->error('forbidden', 'Customer required', 403);
        }

        $wallets->recordOpeningBalance($user);
        $account = $wallets->ensureAccount($user);

        $walletRows = WalletTransaction::query()
            ->with(['order', 'payment'])
            ->where('customer_user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(function (WalletTransaction $row) use ($wallets) {
                $orderNumber = $this->shortOrderNumber($row->order?->public_id);
                $method = $row->payment?->method
                    ? $wallets->methodLabel((string) $row->payment->method)
                    : null;
                $subtitle = $this->displaySubtitle($row->subtitle, $row->order?->public_id);
                $details = array_values(array_filter([
                    $subtitle,
                    $orderNumber && ! str_contains((string) $subtitle, $orderNumber) ? 'طلب #'.$orderNumber : null,
                    $method && ! str_contains((string) $subtitle, $method) ? $method : null,
                ]));

                return [
                    'id' => 'wallet-'.$row->id,
                    'type' => $row->type,
                    'amount_sar' => number_format((float) $row->amount_sar, 2, '.', ''),
                    'title' => $row->title,
                    'subtitle' => $details === [] ? null : implode(' · ', array_unique($details)),
                    'order_number' => $orderNumber,
                    'method_label' => $method,
                    'created_at' => optional($row->created_at)?->toIso8601String(),
                ];
            });

        $linkedPaymentIds = WalletTransaction::query()
            ->where('customer_user_id', $user->id)
            ->whereNotNull('payment_id')
            ->pluck('payment_id');

        $paymentRows = Payment::query()
            ->with('order')
            ->where('customer_user_id', $user->id)
            ->where('purpose', 'order')
            ->where('status', 'captured')
            ->whereNotIn('id', $linkedPaymentIds)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(function (Payment $payment) use ($wallets) {
                $orderNumber = $this->shortOrderNumber($payment->order?->public_id);
                $method = $wallets->methodLabel((string) $payment->method);
                $subtitle = trim(implode(' · ', array_filter([
                    $payment->order?->title,
                    $orderNumber ? 'طلب #'.$orderNumber : null,
                    $method,
                ])));

                return [
                    'id' => 'payment-'.$payment->id,
                    'type' => 'payment',
                    'amount_sar' => number_format((float) $payment->amount_sar, 2, '.', ''),
                    'title' => 'دفع طلب',
                    'subtitle' => $subtitle !== '' ? $subtitle : null,
                    'order_number' => $orderNumber,
                    'method_label' => $method,
                    'created_at' => optional($payment->created_at)?->toIso8601String(),
                ];
            });

        $transactions = $walletRows
            ->concat($paymentRows)
            ->sortByDesc('created_at')
            ->values();

        return $this->ok([
            'balance_sar' => number_format((float) $account->balance_sar, 2, '.', ''),
            'currency' => 'SAR',
            'transactions' => $transactions,
        ]);
    }

    public function topUp(Request $request, WalletService $wallets): JsonResponse
    {
        $user = $request->user();
        if ($user->actor_type !== 'customer') {
            return $this->error('forbidden', 'Customer required', 403);
        }

        $data = $request->validate([
            'amount_sar' => ['required', 'numeric', 'min:10', 'max:2000'],
            'method' => ['required', 'in:applePay,mada,card'],
        ], [
            'amount_sar.required' => 'أدخل مبلغ الشحن',
            'amount_sar.min' => 'مبلغ الشحن يجب أن يكون بين 10 و 2000 ر.س',
            'amount_sar.max' => 'مبلغ الشحن يجب أن يكون بين 10 و 2000 ر.س',
            'method.required' => 'اختر طريقة الدفع',
            'method.in' => 'طريقة الدفع غير مدعومة',
        ]);

        try {
            $wallets->recordOpeningBalance($user);
            $wallets->topUp($user, (float) $data['amount_sar'], $data['method']);
        } catch (\Throwable $e) {
            return $this->error('topup_failed', $e->getMessage(), 422);
        }

        return $this->show($request, $wallets)->setStatusCode(201);
    }

    private function shortOrderNumber(?string $publicId): ?string
    {
        $clean = trim((string) $publicId);
        if ($clean === '') {
            return null;
        }

        return strtoupper(strlen($clean) <= 8 ? $clean : substr($clean, -6));
    }

    private function displaySubtitle(?string $subtitle, ?string $publicId): ?string
    {
        $text = trim((string) $subtitle);
        if ($text === '') {
            return null;
        }
        $clean = trim((string) $publicId);
        if ($clean !== '' && strlen($clean) > 8) {
            $text = str_replace($clean, $this->shortOrderNumber($clean) ?? $clean, $text);
        }

        return $text;
    }
}
