<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderMessageController extends Controller
{
    use ApiResponses;

    public function index(Request $request, Order $order): JsonResponse
    {
        if (! $this->canAccess($request, $order)) {
            return $this->error('forbidden', 'Not allowed', 403);
        }

        $messages = OrderMessage::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($m) => [
                'sender_actor' => $m->sender_actor,
                'body' => $m->body,
                'created_at' => optional($m->created_at)?->toIso8601String(),
            ]);

        return $this->ok($messages);
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        if (! $this->canAccess($request, $order)) {
            return $this->error('forbidden', 'Not allowed', 403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $message = OrderMessage::query()->create([
            'order_id' => $order->id,
            'sender_actor' => $user->actor_type,
            'sender_id' => $user->id,
            'body' => $data['body'],
            'created_at' => now(),
        ]);

        return $this->ok([
            'sender_actor' => $message->sender_actor,
            'body' => $message->body,
            'created_at' => optional($message->created_at)?->toIso8601String(),
        ], 201);
    }

    private function canAccess(Request $request, Order $order): bool
    {
        $user = $request->user();
        $order->loadMissing('assignment');
        if ($user->actor_type === 'customer') {
            return (int) $order->customer_user_id === (int) $user->id;
        }
        if ($user->actor_type === 'captain') {
            return (int) $order->assignment?->captain_user_id === (int) $user->id;
        }

        return false;
    }
}
