<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ServiceType;
use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\OfferResource;
use App\Http\Resources\OrderResource;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Offers\OfferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaptainOrderController extends Controller
{
    use ApiResponses;

    public function demand(Request $request, OfferService $offers): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $offers->expireStaleWaitingOrders();

        $serviceTypes = $this->serviceTypesFor($captain->vehicle_class);

        $orders = Order::query()
            ->with(['customerProfile'])
            ->where('status', OrderStatus::WaitingOffers->value)
            ->whereIn('service_type', $serviceTypes)
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated(
            $orders->through(fn (Order $o) => (new OrderResource($o))->resolve())
        );
    }

    public function index(Request $request): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $tab = $request->string('tab', 'active')->toString();
        $query = Order::query()
            ->with(['assignment.captainProfile', 'latestLocation', 'customerProfile'])
            ->whereHas('assignment', fn ($q) => $q->where('captain_user_id', $captain->user_id))
            ->latest('id');

        $query->when($tab === 'completed', fn ($q) => $q->where('status', 'delivered'))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->when($tab === 'history', fn ($q) => $q->whereIn('status', ['delivered', 'cancelled']))
            ->when($tab === 'active', fn ($q) => $q->whereIn('status', ['offerSelected', 'pickedUp', 'onTheWay']));

        return $this->paginated(
            $query->paginate($this->perPage($request))
                ->through(fn (Order $o) => (new OrderResource($o))->resolve())
        );
    }

    public function current(Request $request): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $order = Order::query()
            ->with(['assignment.captainProfile', 'latestLocation', 'customerProfile.user', 'offers', 'invoice'])
            ->whereHas('assignment', fn ($q) => $q->where('captain_user_id', $captain->user_id)->where('status', 'active'))
            ->whereIn('status', ['offerSelected', 'pickedUp', 'onTheWay'])
            ->latest('id')
            ->first();

        return $this->ok($order ? new OrderResource($order) : null);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $captain = $user->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $order->load(['assignment.captainProfile', 'latestLocation', 'customerProfile.user', 'offers', 'invoice']);

        $assigned = $order->assignment && (int) $order->assignment->captain_user_id === (int) $user->id;
        $openForBid = $order->status === OrderStatus::WaitingOffers->value
            && $captain->isApproved()
            && in_array($order->service_type, $this->serviceTypesFor($captain->vehicle_class), true);

        if (! $assigned && ! $openForBid) {
            return $this->error('forbidden', 'Not allowed', 403);
        }

        return $this->ok(new OrderResource($order));
    }

    public function myOffers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $rows = Offer::query()
            ->with('order')
            ->where('captain_user_id', $user->id)
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated($rows->through(function (Offer $offer) {
            $payload = (new OfferResource($offer))->resolve();
            $payload['order_id'] = $offer->order?->public_id;
            $payload['order_status'] = $offer->order?->status;
            $payload['order_title'] = $offer->order?->title;

            return $payload;
        }));
    }

    public function submitOffer(Request $request, Order $order, OfferService $offers): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $captain = $user->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $data = $request->validate([
            'price_sar' => ['required', 'numeric', 'min:1'],
            'eta_minutes' => ['required', 'integer', 'min:1'],
            'distance_km' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $offer = $offers->submit(
                $order,
                $captain,
                (float) $data['price_sar'],
                (int) $data['eta_minutes'],
                isset($data['distance_km']) ? (float) $data['distance_km'] : null,
            );
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), 'not approved')) {
                return $this->error('kyc_required', $e->getMessage(), 403);
            }

            return $this->error('offer_rejected', $e->getMessage(), 422);
        }

        return $this->ok(new OfferResource($offer), 201);
    }

    public function withdrawOffer(Request $request, Offer $offer, OfferService $offers): JsonResponse
    {
        if ($request->user()->id !== $offer->captain_user_id) {
            return $this->error('forbidden', 'Not your offer', 403);
        }

        try {
            $offer = $offers->withdraw($offer);
        } catch (\Throwable $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok(new OfferResource($offer));
    }

    public function presence(Request $request): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $data = $request->validate([
            'presence' => ['required', 'in:online,offline'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $captain->update(['presence' => $data['presence']]);

        return $this->ok(['presence' => $captain->presence]);
    }

    /**
     * @return list<string>
     */
    private function serviceTypesFor(string $vehicleClass): array
    {
        return array_map(
            fn (ServiceType $t) => $t->value,
            array_values(array_filter(
                ServiceType::orderable(),
                fn (ServiceType $t) => $t->vehicleClass() === $vehicleClass
            ))
        );
    }

    private function approvedCaptain(Request $request): \App\Models\Captain|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $captain = $user->captain;
        if (! $captain || ! $captain->isApproved()) {
            return $this->error('forbidden', 'Approved captain required', 403);
        }

        return $captain;
    }
}
