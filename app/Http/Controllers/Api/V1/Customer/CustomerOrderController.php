<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Orders\ServiceType;
use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerOrderResource;
use App\Http\Resources\OfferResource;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Dispatch\OrderDispatchService;
use App\Services\Offers\OfferService;
use App\Services\Orders\DeliveryCodeService;
use App\Services\Orders\OrderService;
use App\Services\Pricing\PricingService;
use App\Services\Pricing\TaxService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use ValueError;

class CustomerOrderController extends Controller
{
    use ApiResponses;

    public function index(Request $request, OrderDispatchService $dispatch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dispatch->settleForCustomer((int) $user->id);

        $tab = $request->string('tab', 'current')->toString();
        $query = Order::query()
            ->with(CustomerOrderResource::RELATIONS)
            ->where('customer_user_id', $user->id)
            ->latest('id');

        $query->when($tab === 'completed', fn ($q) => $q->whereIn('status', ['delivered', 'completed']))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->when($tab === 'current', fn ($q) => $q->whereIn('status', [
                'waitingOffers',
                'offerSelected',
                'pickedUp',
                'onTheWay',
            ]));

        return $this->paginated(
            $query->paginate($this->perPage($request))
                ->through(fn (Order $o) => (new CustomerOrderResource($o))->resolve())
        );
    }

    public function store(Request $request, OrderService $orders): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'service_type' => ['required', 'string', Rule::in(array_map(fn (ServiceType $t) => $t->value, ServiceType::cases()))],
            'title' => ['nullable', 'string', 'max:180'],
            'payload' => ['nullable', 'array'],
            'coupon_code' => ['nullable', 'string', 'max:32'],
            'pickup_address' => ['nullable', 'string', 'max:255'],
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'delivery_address' => ['nullable', 'string', 'max:255'],
            'delivery_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'delivery_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'service_area_id' => ['nullable', 'integer', 'exists:service_areas,id'],
        ]);

        try {
            $type = ServiceType::from($data['service_type']);
        } catch (ValueError) {
            return $this->error('validation_error', 'Unknown service type', 422);
        }

        if (! $type->createsOrder()) {
            return $this->error('service_not_orderable', 'carRental is not an order', 422);
        }

        $order = $orders->create(
            $user->id,
            $type,
            $data['payload'] ?? [],
            $data['title'] ?? null,
            $data['coupon_code'] ?? null,
            array_intersect_key($data, array_flip([
                'pickup_address', 'pickup_lat', 'pickup_lng',
                'delivery_address', 'delivery_lat', 'delivery_lng',
                'service_area_id',
            ])),
        );

        return $this->ok($this->present($order), 201);
    }

    public function quote(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'service_type' => ['required', 'string', Rule::in(array_map(fn (ServiceType $t) => $t->value, ServiceType::cases()))],
            'payload' => ['nullable', 'array'],
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'delivery_lat' => ['required', 'numeric', 'between:-90,90'],
            'delivery_lng' => ['required', 'numeric', 'between:-180,180'],
            'service_area_id' => ['nullable', 'integer', 'exists:service_areas,id'],
        ]);

        $order = new Order([
            'service_type' => $data['service_type'],
            'service_area_id' => $data['service_area_id'] ?? null,
            'pickup_lat' => $data['pickup_lat'] ?? null,
            'pickup_lng' => $data['pickup_lng'] ?? null,
            'delivery_lat' => $data['delivery_lat'],
            'delivery_lng' => $data['delivery_lng'],
            'payload' => $data['payload'] ?? [],
            'created_at' => now(),
        ]);
        $order->pricing_snapshot_json = $pricing->snapshot($pricing->resolveRuleForOrder($order, now()));

        return $this->ok($pricing->quoteOrder($order));
    }

    public function show(Request $request, Order $order, OrderDispatchService $dispatch): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $dispatch->settle($order);

        return $this->ok($this->present($order));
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
            $order = $orders->cancel($order, 'customer', $data['reason'] ?? 'customer_cancel', actorUserId: (int) $request->user()->id);
        } catch (InvalidArgumentException|DomainException $e) {
            return $this->error('invalid_transition', $e->getMessage(), 422);
        }

        return $this->ok($this->present($order));
    }

    public function resend(Request $request, Order $order, OrderDispatchService $dispatch): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        try {
            $order = $dispatch->resend($order, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error('resend_unavailable', $e->getMessage(), 422);
        }

        return $this->ok($this->present($order));
    }

    public function offers(Request $request, Order $order, OrderDispatchService $dispatch): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        $dispatch->settle($order);

        return $this->ok(OfferResource::collection($this->currentOffers($order)));
    }

    public function acceptOffer(Request $request, Order $order, Offer $offer, OfferService $offers): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        try {
            $offers->accept($order, $offer);
        } catch (InvalidArgumentException|DomainException $e) {
            return $this->error('invalid_transition', $e->getMessage(), 422);
        }

        return $this->ok($this->present($order));
    }

    public function deliveryCode(Request $request, Order $order, DeliveryCodeService $codes): JsonResponse
    {
        if ($request->user()->id !== $order->customer_user_id) {
            return $this->error('forbidden', 'Not your order', 403);
        }

        try {
            return $this->ok($codes->revealForCustomer($order, (int) $request->user()->id));
        } catch (\InvalidArgumentException $e) {
            $message = match ($e->getMessage()) {
                'Not your order' => 'Not your order',
                'Delivery code already used' => 'رمز التسليم مستخدم مسبقاً',
                'Delivery code expired' => 'رمز التسليم منتهٍ',
                default => 'رمز التسليم غير متاح لهذا الطلب',
            };
            $status = $e->getMessage() === 'Not your order' ? 403 : 422;

            return $this->error('delivery_code_unavailable', $message, $status);
        }
    }

    private function present(Order $order): CustomerOrderResource
    {
        app(TaxService::class)->sync($order);
        if (! isset(($order->pricing_snapshot_json ?? [])['quote_frozen_at'])) {
            app(PricingService::class)->freezeQuote($order);
        }
        $order->refresh()->load([...CustomerOrderResource::RELATIONS, 'invoice']);
        $order->setRelation('offers', $this->currentOffers($order));

        return new CustomerOrderResource($order);
    }

    /**
     * Offers of the latest attempt only. Older ones stay in the database for the admin.
     *
     * @return Collection<int, Offer>
     */
    private function currentOffers(Order $order): Collection
    {
        $attemptId = $order->latestSearchAttempt()->value('id');

        return $order->offers()
            ->with('order')
            ->when($attemptId, fn ($q) => $q->where('search_attempt_id', $attemptId))
            ->whereNotIn('status', ['withdrawn', 'voided'])
            ->latest('id')
            ->get();
    }
}
