<?php

namespace App\Http\Controllers\Api\V1\Shared;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Rating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RatingController extends Controller
{
    use ApiResponses;

    public function store(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'stars' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        if ($order->status !== 'delivered') {
            return $this->error('invalid_state', 'Rate only after delivery', 422);
        }

        $order->loadMissing('assignment');

        if ($user->actor_type === 'customer' && (int) $order->customer_user_id === (int) $user->id) {
            $direction = 'customer_to_captain';
        } elseif ($user->actor_type === 'captain' && (int) $order->assignment?->captain_user_id === (int) $user->id) {
            $direction = 'captain_to_customer';
        } else {
            return $this->error('forbidden', 'Not allowed', 403);
        }

        $rating = Rating::query()->updateOrCreate(
            ['order_id' => $order->id, 'direction' => $direction],
            ['stars' => $data['stars'], 'comment' => $data['comment'] ?? null]
        );

        if ($direction === 'customer_to_captain' && $order->assignment?->captain_user_id) {
            $avg = Rating::query()
                ->where('direction', 'customer_to_captain')
                ->whereIn('order_id', \App\Models\Assignment::query()
                    ->where('captain_user_id', $order->assignment->captain_user_id)
                    ->select('order_id'))
                ->avg('stars');
            \App\Models\Captain::query()
                ->where('user_id', $order->assignment->captain_user_id)
                ->update(['rating_avg' => round((float) $avg, 2)]);
        }

        return $this->ok([
            'direction' => $rating->direction,
            'stars' => $rating->stars,
            'comment' => $rating->comment,
        ], 201);
    }
}
