<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Orders\ServiceType;
use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\OfferResource;
use App\Http\Resources\OrderResource;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Offers\OfferService;
use App\Services\Orders\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderController extends Controller
{
    use ApiResponses;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->actor_type !== 'customer') {
            return $this->error('forbidden', 'Customer token required', 403);
        }

        $tab = $request->string('tab', 'current')->toString();
        $query = Order::query()->where('customer_user_id', $user->id)->latest('id');

        $query->when($tab === 'completed', fn ($q) => $q->where('status', 'delivered'))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->when($tab === 'current', fn ($q) => $q->whereNotIn('status', ['delivered', 'cancelled']));

        return $this->paginated(
            $query->paginate((int) $request->input('per_page', 25))
                ->through(fn (Order $o) => (new OrderResource($o))->resolve())
        );
    }

    public function store(Request $request, OrderService $orders): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->actor_type !== 'customer') {
            return $this->error('forbidden', 'Customer token required', 403);
        }

        $data = $request->validate([
            'service_type' => ['required', 'string'],
            'title' => ['nullable', 'string', 'max:180'],
            'payload' => ['nullable', 'array'],
            'coupon_code' => ['nullable', 'string', 'max:32'],
        ]);

        $type = ServiceType::from($data['service_type']);
        if (! $type->createsOrder()) {
            return $this->error('service_not_orderable', 'carRental is not an order', 422);
        }

        $order = $orders->create(
            $user->id,
            $type,
            $data['payload'] ?? [],
            $data['title'] ?? null,
            $data['coupon_code'] ?? null,
        );

        return $this->ok(new OrderResource($order), 201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $order->load('offers');

        return $this->ok(new OrderResource($order));
    }

    public function cancel(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $order = $orders->cancel($order, 'customer', $data['reason'] ?? 'customer_cancel');
        } catch (\Throwable $e) {
            return $this->error('invalid_transition', $e->getMessage(), 422);
        }

        return $this->ok(new OrderResource($order));
    }

    public function offers(Request $request, Order $order): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        return $this->ok(OfferResource::collection($order->offers()->latest('id')->get()));
    }

    public function acceptOffer(Request $request, Order $order, Offer $offer, OfferService $offers): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        try {
            $offers->accept($order, $offer);
        } catch (\Throwable $e) {
            return $this->error('invalid_transition', $e->getMessage(), 422);
        }

        return $this->ok(new OrderResource($order->fresh('offers')));
    }
}
