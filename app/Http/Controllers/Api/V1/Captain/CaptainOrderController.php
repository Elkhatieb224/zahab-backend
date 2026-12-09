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

    public function demand(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $captain = $user->captain;
        if (! $captain || ! $captain->isApproved()) {
            return $this->error('forbidden', 'Approved captain required', 403);
        }

        $vehicleClass = $captain->vehicle_class;
        $serviceTypes = array_map(
            fn (ServiceType $t) => $t->value,
            array_values(array_filter(
                ServiceType::orderable(),
                fn (ServiceType $t) => $t->vehicleClass() === $vehicleClass
            ))
        );

        $orders = Order::query()
            ->where('status', OrderStatus::WaitingOffers->value)
            ->whereIn('service_type', $serviceTypes)
            ->latest('id')
            ->paginate((int) $request->input('per_page', 25));

        return $this->paginated(
            $orders->through(fn (Order $o) => (new OrderResource($o))->resolve())
        );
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
        /** @var User $user */
        $user = $request->user();
        $captain = $user->captain;
        if (! $captain || ! $captain->isApproved()) {
            return $this->error('forbidden', 'Approved captain required', 403);
        }

        $data = $request->validate([
            'presence' => ['required', 'in:online,offline'],
        ]);

        $captain->update(['presence' => $data['presence']]);

        return $this->ok(['presence' => $captain->presence]);
    }
}
