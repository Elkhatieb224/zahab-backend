<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainLocationController extends Controller
{
    use ApiResponses;

    public function store(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:250'],
            'recorded_at' => ['nullable', 'date'],
        ]);

        try {
            $location = $orders->recordCaptainLocation(
                $order,
                (int) $request->user()->id,
                (float) $data['lat'],
                (float) $data['lng'],
                isset($data['heading']) ? (float) $data['heading'] : null,
                isset($data['speed_kmh']) ? (float) $data['speed_kmh'] : null,
                isset($data['recorded_at']) ? new \DateTimeImmutable($data['recorded_at']) : null,
            );
        } catch (\Throwable $e) {
            $code = str_contains($e->getMessage(), 'Not your') ? 403 : 422;

            return $this->error($code === 403 ? 'forbidden' : 'invalid_location', $e->getMessage(), $code);
        }

        return $this->ok([
            'order_id' => $order->public_id,
            'lat' => (float) $location->lat,
            'lng' => (float) $location->lng,
            'recorded_at' => optional($location->recorded_at)?->toIso8601String(),
        ]);
    }
}
