<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        $query = Order::query()->latest('id');

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $perPage = min(100, max(1, (int) $request->input('per_page', 25)));

        return $this->paginated(
            $query->paginate($perPage)->through(fn (Order $o) => (new OrderResource($o))->resolve())
        );
    }

    public function show(Order $order): JsonResponse
    {
        $order->load(['offers', 'assignment', 'invoice.lines']);

        return $this->ok(new OrderResource($order));
    }
}
