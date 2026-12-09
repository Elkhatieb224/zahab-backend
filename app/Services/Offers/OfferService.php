<?php

namespace App\Services\Offers;

use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderStatus;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OfferService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly AuditLogger $audit,
    ) {}

    public function submit(Order $order, Captain $captain, float $price, int $etaMinutes, ?float $distanceKm = null): Offer
    {
        if ($order->status !== OrderStatus::WaitingOffers->value) {
            throw new InvalidArgumentException('Order is not accepting offers');
        }

        if (! $captain->isApproved()) {
            throw new InvalidArgumentException('Captain not approved');
        }

        if ($captain->presence !== 'online') {
            throw new InvalidArgumentException('Captain must be online');
        }

        $pendingExists = Offer::query()
            ->where('order_id', $order->id)
            ->where('captain_user_id', $captain->user_id)
            ->where('status', 'pending')
            ->exists();

        if ($pendingExists) {
            throw new InvalidArgumentException('Pending offer already exists');
        }

        return DB::transaction(function () use ($order, $captain, $price, $etaMinutes, $distanceKm) {
            $offer = Offer::query()->create([
                'order_id' => $order->id,
                'captain_user_id' => $captain->user_id,
                'price_sar' => $price,
                'eta_minutes' => $etaMinutes,
                'distance_km' => $distanceKm,
                'rating_snapshot' => $captain->rating_avg,
                'trips_count_snapshot' => $captain->trips_count,
                'courier_name_snapshot' => $captain->full_name,
                'is_lowest_price' => false,
                'status' => 'pending',
            ]);

            $order->increment('offers_count');
            $this->recomputeLowest($order);

            return $offer->refresh();
        });
    }

    public function accept(Order $order, Offer $offer, ?int $adminId = null): Assignment
    {
        if ($offer->order_id !== $order->id) {
            throw new InvalidArgumentException('Offer does not belong to order');
        }

        if ($offer->status !== 'pending') {
            throw new InvalidArgumentException('Offer is not pending');
        }

        $this->stateMachine->assertTransition($order->status, OrderStatus::OfferSelected);

        return DB::transaction(function () use ($order, $offer, $adminId) {
            $previousStatus = $order->status;
            $offer->update(['status' => 'accepted']);

            Offer::query()
                ->where('order_id', $order->id)
                ->where('id', '!=', $offer->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);

            $order->fill([
                'status' => OrderStatus::OfferSelected->value,
                'price_sar' => $offer->price_sar,
                'delivery_fee_sar' => $offer->price_sar,
                'accepted_at' => now(),
                'status_changed_at' => now(),
            ])->save();

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => $previousStatus,
                'to_status' => OrderStatus::OfferSelected->value,
                'reason' => 'Offer #'.$offer->id.' accepted',
                'actor_type' => $adminId ? 'admin' : 'customer',
                'actor_id' => $adminId ?? $order->customer_user_id,
                'created_at' => now(),
            ]);

            $assignment = Assignment::query()->create([
                'order_id' => $order->id,
                'offer_id' => $offer->id,
                'captain_user_id' => $offer->captain_user_id,
                'status' => 'active',
                'assigned_at' => now(),
            ]);

            $this->audit->log(
                action: 'offer.accept',
                entityType: 'order',
                entityId: (string) $order->id,
                after: ['offer_id' => $offer->id, 'status' => $order->status, 'delivery_fee_sar' => (string) $offer->price_sar],
                actorAdminId: $adminId,
            );

            return $assignment;
        });
    }

    public function withdraw(Offer $offer): Offer
    {
        if ($offer->status !== 'pending') {
            throw new InvalidArgumentException('Only pending offers can be withdrawn');
        }

        $offer->update(['status' => 'withdrawn']);
        $this->recomputeLowest(Order::query()->findOrFail($offer->order_id));

        return $offer->refresh();
    }

    public function void(Offer $offer, int $adminId, ?string $reason = null): Offer
    {
        return DB::transaction(function () use ($offer, $adminId, $reason) {
            $offer->update(['status' => 'voided']);
            $this->audit->log(
                action: 'offer.void',
                entityType: 'offer',
                entityId: (string) $offer->id,
                reason: $reason,
                actorAdminId: $adminId,
            );
            $this->recomputeLowest(Order::query()->findOrFail($offer->order_id));

            return $offer->refresh();
        });
    }

    private function recomputeLowest(Order $order): void
    {
        $pending = Offer::query()
            ->where('order_id', $order->id)
            ->where('status', 'pending')
            ->orderBy('price_sar')
            ->get();

        Offer::query()->where('order_id', $order->id)->update(['is_lowest_price' => false]);

        if ($pending->isNotEmpty()) {
            Offer::query()->where('id', $pending->first()->id)->update(['is_lowest_price' => true]);
        }
    }
}
