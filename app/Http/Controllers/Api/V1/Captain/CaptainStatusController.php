<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Domain\Orders\OrderStatus;
use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainStatusController extends Controller
{
    use ApiResponses;

    public function update(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $assignment = $order->assignment;
        if (! $assignment || $assignment->captain_user_id !== $request->user()->id) {
            return $this->error('forbidden', 'Not your assignment', 403);
        }

        $data = $request->validate([
            'status' => ['required', 'in:pickedUp,onTheWay,delivered'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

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

        return $this->ok(new OrderResource($order));
    }

    public function pickedUp(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $request->merge(['status' => 'pickedUp']);

        return $this->update($request, $order, $orders);
    }

    public function onTheWay(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $request->merge(['status' => 'onTheWay']);

        return $this->update($request, $order, $orders);
    }

    public function delivered(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $request->merge(['status' => 'delivered']);

        return $this->update($request, $order, $orders);
    }
}
