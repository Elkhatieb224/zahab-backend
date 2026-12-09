<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerPaymentController extends Controller
{
    use ApiResponses;

    public function store(Request $request, Order $order, PaymentService $payments): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $data = $request->validate([
            'method' => ['required', 'in:applePay,mada,card,wallet'],
            'provider' => ['sometimes', 'in:stub'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key');
        if (is_string($idempotencyKey) && strlen($idempotencyKey) > 64) {
            return $this->error('validation_error', 'Idempotency-Key is too long', 422);
        }

        try {
            $payment = $payments->stubCapture(
                $request->user(),
                $order,
                $data['method'],
                is_string($idempotencyKey) ? $idempotencyKey : null,
            );
        } catch (\Throwable $e) {
            return $this->error('payment_failed', $e->getMessage(), 422);
        }

        return $this->ok([
            'id' => $payment->public_id,
            'status' => $payment->status,
            'provider' => 'stub',
            'amount_sar' => number_format((float) $payment->amount_sar, 2, '.', ''),
            'currency' => 'SAR',
            'method' => $payment->method,
            'stub' => true,
            'production_gateway' => false,
            'note' => 'Stub provider only. Not a production payment capture.',
        ], 201);
    }
}
