<?php

namespace App\Http\Controllers\Api\V1\Captain;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\CaptainOrderResource;
use App\Http\Resources\OfferResource;
use App\Http\Resources\OpenOrderResource;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Dispatch\CaptainAvailability;
use App\Services\Dispatch\CaptainLocations;
use App\Services\Dispatch\DispatchSettings;
use App\Services\Dispatch\OrderDispatchService;
use App\Services\Offers\OfferService;
use App\Services\Orders\OrderService;
use App\Services\Pricing\PricingService;
use App\Support\Geo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class CaptainOrderController extends Controller
{
    use ApiResponses;

    /** Reasons a captain can give for dropping the next order. */
    private const CANCEL_REASONS = [
        'current_trip_delayed' => 'طلبي الحالي سيتأخر',
        'too_far' => 'المسافة بعيدة',
        'vehicle_problem' => 'عطل في المركبة',
        'personal_reason' => 'ظرف طارئ',
        'customer_unreachable' => 'تعذر التواصل مع العميل',
        'other' => 'سبب آخر',
    ];

    /**
     * Everything the app needs when it opens or reconnects. The app shows this, never its own guess.
     */
    public function state(Request $request, CaptainAvailability $availability, DispatchSettings $settings): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        return $this->ok([
            ...$availability->state($captain),
            'current_order' => $this->heldOrder($captain, 'active'),
            'queued_order' => $this->heldOrder($captain, 'queued'),
            'tracking' => $settings->trackingPolicy(),
            'cancel_reasons' => self::CANCEL_REASONS,
        ]);
    }

    public function demand(Request $request, OrderDispatchService $dispatch, CaptainAvailability $availability, PricingService $pricing): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $orders = $dispatch->ordersFor($captain);
        $perPage = $this->perPage($request);
        $page = max(1, $request->integer('page', 1));
        $shown = $orders->forPage($page, $perPage)->values();
        $dispatch->markListed($captain, $shown);

        $response = $this->paginated(new LengthAwarePaginator(
            $shown->map(fn (Order $o) => $this->openOrder($o, $captain, $pricing))->all(), $orders->count(), $perPage, $page,
        ));
        $body = $response->getData(true);
        $body['meta']['availability'] = $availability->state($captain);

        return $response->setData($body);
    }

    public function index(Request $request): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $tab = $request->string('tab', 'active')->toString();
        $query = Order::query()
            ->with(CaptainOrderResource::RELATIONS)
            ->whereHas('assignment', fn ($q) => $q
                ->where('captain_user_id', $captain->user_id)
                ->where(fn ($open) => $open
                    ->whereIn('assignments.status', ['active', 'queued'])
                    ->orWhereIn('orders.status', ['delivered', 'cancelled'])))
            ->latest('id');

        $query->when($tab === 'completed', fn ($q) => $q->where('status', 'delivered'))
            ->when($tab === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->when($tab === 'history', fn ($q) => $q->whereIn('status', ['delivered', 'cancelled']))
            ->when($tab === 'active', fn ($q) => $q->whereIn('status', ['offerSelected', 'pickedUp', 'onTheWay']));

        return $this->paginated(
            $query->paginate($this->perPage($request))
                ->through(fn (Order $o) => (new CaptainOrderResource($o))->resolve())
        );
    }

    public function current(Request $request): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        return $this->ok($this->heldOrder($captain, 'active'));
    }

    public function collectPlace(Request $request, Order $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $order->isHeldBy((int) $user->id)) {
            return $this->error('forbidden', 'Not your assignment', 403);
        }
        if ($order->service_type !== 'storeOrder' || $order->status !== 'offerSelected') {
            return $this->error('place_not_collectable', 'لا يمكن تسجيل الاستلام في هذه الحالة', 422);
        }

        $data = $request->validate([
            'category' => ['required', 'string', 'max:32'],
        ]);
        $payload = is_array($order->payload) ? $order->payload : [];
        $categories = array_map('strval', is_array($payload['categories'] ?? null) ? $payload['categories'] : []);
        if (! in_array($data['category'], $categories, true)) {
            return $this->error('unknown_place', 'هذا المكان ليس ضمن الطلب', 422);
        }

        $collected = array_values(array_unique(array_map(
            'strval',
            is_array($payload['collected_places'] ?? null) ? $payload['collected_places'] : [],
        )));
        if (! in_array($data['category'], $collected, true)) {
            $collected[] = $data['category'];
        }
        $payload['collected_places'] = $collected;
        $order->forceFill(['payload' => $payload])->save();

        return $this->ok(new CaptainOrderResource($order->fresh()->load(CaptainOrderResource::RELATIONS)));
    }

    public function show(Request $request, Order $order, OrderDispatchService $dispatch, PricingService $pricing): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $captain = $user->captain;
        if (! $captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        if ($order->isHeldBy((int) $user->id)) {
            return $this->ok(new CaptainOrderResource($order->load(CaptainOrderResource::RELATIONS)));
        }

        $dispatch->settle($order);
        $order->refresh();
        if (! $dispatch->mayView($order, $captain)) {
            return $this->error('order_unavailable', 'هذا الطلب لم يعد متاحًا', 403);
        }

        $attempt = $order->latestSearchAttempt;
        $order->setAttribute('bid_expires_at', $attempt?->expires_at);
        if ($attempt?->hasCenter() && Geo::isValid($captain->last_lat, $captain->last_lng)) {
            $order->setAttribute('bid_distance_km', round(Geo::distanceKm($captain->last_lat, $captain->last_lng, $attempt->center_lat, $attempt->center_lng), 2));
        }

        return $this->ok($this->openOrder($order, $captain, $pricing));
    }

    /** @return array<string, mixed> */
    private function openOrder(Order $order, Captain $captain, PricingService $pricing): array
    {
        foreach ($pricing->suggestedOffer($order, $captain) as $key => $value) {
            $order->setAttribute($key, $value);
        }

        return (new OpenOrderResource($order))->resolve();
    }

    public function myOffers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }

        $rows = Offer::query()
            ->with(['order.assignment', 'order.customerProfile.user', 'order.invoice'])
            ->where('captain_user_id', $user->id)
            ->latest('id')
            ->paginate($this->perPage($request));

        return $this->paginated($rows->through(
            fn (Offer $offer) => $this->presentCaptainOffer($offer, (int) $user->id)
        ));
    }

    public function showOffer(Request $request, Offer $offer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->captain) {
            return $this->error('forbidden', 'Captain required', 403);
        }
        if ((int) $offer->captain_user_id !== (int) $user->id) {
            return $this->error('forbidden', 'Not your offer', 403);
        }

        $offer->load(['order.assignment', 'order.customerProfile.user', 'order.invoice']);

        return $this->ok($this->presentCaptainOffer($offer, (int) $user->id));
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
        ]);

        try {
            $offer = $offers->submit(
                $order,
                $captain,
                (float) $data['price_sar'],
                (int) $data['eta_minutes'],
            );
        } catch (InvalidArgumentException $e) {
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
        } catch (InvalidArgumentException $e) {
            return $this->error('invalid_state', $e->getMessage(), 422);
        }

        return $this->ok(new OfferResource($offer));
    }

    public function presence(Request $request, CaptainLocations $locations, CaptainAvailability $availability): JsonResponse
    {
        $captain = $this->approvedCaptain($request);
        if ($captain instanceof JsonResponse) {
            return $captain;
        }

        $data = $request->validate([
            'presence' => ['required', 'in:online,offline'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);

        $captain->update(['presence' => $data['presence']]);
        if (isset($data['lat'], $data['lng']) && Geo::isValid($data['lat'], $data['lng'])) {
            $locations->update((int) $captain->user_id, (float) $data['lat'], (float) $data['lng']);
        }

        return $this->ok($availability->state($captain->refresh()));
    }

    public function cancelQueued(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(self::CANCEL_REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $orders->cancelQueued($order, (int) $request->user()->id, $data['reason'], $data['note'] ?? null);
        } catch (InvalidArgumentException $e) {
            $isForeign = $e->getMessage() === 'Not your assignment';

            return $this->error($isForeign ? 'forbidden' : 'cancel_unavailable', $e->getMessage(), $isForeign ? 403 : 422);
        }

        return $this->ok(['cancelled' => true]);
    }

    public function cancelAssigned(Request $request, Order $order, OrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(self::CANCEL_REASONS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $orders->cancelAssigned($order, (int) $request->user()->id, $data['reason'], $data['note'] ?? null);
        } catch (InvalidArgumentException $e) {
            $isForeign = $e->getMessage() === 'Not your assignment';

            return $this->error($isForeign ? 'forbidden' : 'cancel_unavailable', $e->getMessage(), $isForeign ? 403 : 422);
        }

        return $this->ok(['cancelled' => true]);
    }

    /** @return array<string, mixed> */
    private function presentCaptainOffer(Offer $offer, int $captainUserId): array
    {
        $order = $offer->order;
        $payload = (new OfferResource($offer))->resolve();
        $payload['order_id'] = $order?->public_id;
        $payload['order_status'] = $order?->status;
        $payload['order_title'] = $order?->title;
        $payload['service_type'] = $order?->service_type;
        $payload['closed_reason'] = $offer->closed_reason;

        $held = $order !== null && $order->isHeldBy($captainUserId);
        $open = $held && in_array($order->status, ['offerSelected', 'pickedUp', 'onTheWay'], true);
        $payload['can_chat'] = $open;
        $payload['can_cancel'] = $open;

        if ($order) {
            $payload['order'] = $held
                ? (new CaptainOrderResource($order))->resolve()
                : $this->offerOrderSnapshot($order);
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function offerOrderSnapshot(Order $order): array
    {
        return [
            'id' => $order->public_id,
            'service_type' => $order->service_type,
            'status' => $order->status,
            'title' => $order->title,
            'payload' => array_intersect_key($order->payload ?? [], array_flip([
                'description', 'categories', 'notes', 'places', 'items', 'lines', 'tab', 'quantity', 'large_cylinder', 'water', 'from', 'to', 'preferred_store', 'refill_own',
            ])),
            'pickup_address' => $order->pickup_address,
            'pickup_lat' => $order->pickup_lat !== null ? (float) $order->pickup_lat : null,
            'pickup_lng' => $order->pickup_lng !== null ? (float) $order->pickup_lng : null,
            'delivery_address' => $order->delivery_address,
            'delivery_lat' => $order->delivery_lat !== null ? (float) $order->delivery_lat : null,
            'delivery_lng' => $order->delivery_lng !== null ? (float) $order->delivery_lng : null,
        ];
    }

    private function heldOrder(Captain $captain, string $assignmentStatus): ?CaptainOrderResource
    {
        $order = Order::query()
            ->with(CaptainOrderResource::RELATIONS)
            ->whereHas('assignment', fn ($q) => $q
                ->where('captain_user_id', $captain->user_id)
                ->where('status', $assignmentStatus))
            ->latest('id')
            ->first();

        return $order ? new CaptainOrderResource($order) : null;
    }

    private function approvedCaptain(Request $request): Captain|JsonResponse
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
