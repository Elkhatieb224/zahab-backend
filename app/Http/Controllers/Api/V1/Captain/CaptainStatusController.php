<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Domain\Orders\OrderStatus;
use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Orders\DeliveryCodeService;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainStatusController extends Controller
{
    use ApiResponses;

    public function update(Request $request, Order $order, OrderService $orders, DeliveryCodeService $codes): JsonResponse
    {
        $assignment = $order->assignment;
        if (! $assignment || $assignment->captain_user_id !== $request->user()->id) {
            return $this->error('forbidden', 'Not your assignment', 403);
        }

        $data = $request->validate([
            'status' => ['required', 'in:pickedUp,onTheWay,delivered'],
            'note' => ['nullable', 'string', 'max:500'],
            'delivery_code' => ['nullable', 'string', 'max:8'],
        ]);

        if ($data['status'] === OrderStatus::Delivered->value) {
            return $this->deliver($request, $order, $codes, $data['delivery_code'] ?? null);
        }

        try {
            $order = $orders->transition(
                $order->load('assignment'),
                OrderStatus::from($data['status']),
                null,
                $data['note'] ?? null,
            );
        } catch (\Throwable $e) {
            return $this->error('invalid_transition', $e->getMessage(), 422);
        }

        return $this->ok(new OrderResource($order->load(['assignment.captainProfile', 'latestLocation', 'customerProfile'])));
    }

    public function pickedUp(Request $request, Order $order, OrderService $orders, DeliveryCodeService $codes): JsonResponse
    {
        $request->merge(['status' => 'pickedUp']);

        return $this->update($request, $order, $orders, $codes);
    }

    public function onTheWay(Request $request, Order $order, OrderService $orders, DeliveryCodeService $codes): JsonResponse
    {
        $request->merge(['status' => 'onTheWay']);

        return $this->update($request, $order, $orders, $codes);
    }

    public function delivered(Request $request, Order $order, OrderService $orders, DeliveryCodeService $codes): JsonResponse
    {
        $request->merge(['status' => 'delivered']);

        return $this->update($request, $order, $orders, $codes);
    }

    private function deliver(Request $request, Order $order, DeliveryCodeService $codes, ?string $code): JsonResponse
    {
        if ($code === null || trim($code) === '') {
            return $this->error('delivery_code_required', 'رمز التسليم مطلوب', 422);
        }

        try {
            $order = $codes->confirm($order, (int) $request->user()->id, $code);
        } catch (\InvalidArgumentException $e) {
            return $this->error(
                $this->deliveryErrorCode($e->getMessage()),
                $this->deliveryErrorMessage($e->getMessage()),
                $e->getMessage() === 'Not your assignment' ? 403 : 422,
            );
        }

        return $this->ok(new OrderResource($order->load(['assignment.captainProfile', 'latestLocation', 'customerProfile'])));
    }

    private function deliveryErrorCode(string $reason): string
    {
        return match ($reason) {
            'Not your assignment' => 'forbidden',
            'Invalid delivery code' => 'delivery_code_invalid',
            'Delivery code expired' => 'delivery_code_expired',
            'Delivery code already used' => 'delivery_code_used',
            'Delivery code attempts exceeded' => 'delivery_code_locked',
            'Order is not ready for delivery' => 'delivery_not_ready',
            default => 'delivery_code_rejected',
        };
    }

    private function deliveryErrorMessage(string $reason): string
    {
        return match ($reason) {
            'Not your assignment' => 'هذا الطلب غير مسند إليك',
            'Invalid delivery code' => 'رمز التسليم غير صحيح',
            'Delivery code expired' => 'رمز التسليم منتهٍ',
            'Delivery code already used' => 'رمز التسليم مستخدم مسبقاً',
            'Delivery code attempts exceeded' => 'تم تجاوز عدد محاولات رمز التسليم',
            'Order is not ready for delivery' => 'حالة الطلب لا تسمح بالتسليم',
            'Delivery code is missing' => 'رمز التسليم غير متاح لهذا الطلب',
            default => 'تعذر تأكيد التسليم',
        };
    }
}
