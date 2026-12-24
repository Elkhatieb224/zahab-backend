<?php

namespace App\Services\Offers;

use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ServiceType;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Setting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Services\Orders\DeliveryCodeService;
use App\Services\Orders\OrderService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OfferService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly DeliveryCodeService $deliveryCodes,
    ) {}

    public function offerWindowMinutes(): int
    {
        $fromSetting = Setting::getValue('offer_window_minutes', null);
        if (is_numeric($fromSetting)) {
            return max(1, (int) $fromSetting);
        }

        return max(1, (int) config('zahab.offer_window_minutes', 15));
    }

    public function expireStaleWaitingOrders(): int
    {
        $cutoff = now()->subMinutes($this->offerWindowMinutes());
        $orders = app(OrderService::class);
        $expired = 0;

        Order::query()
            ->where('status', OrderStatus::WaitingOffers->value)
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->each(function (Order $order) use ($orders, &$expired): void {
                try {
                    $orders->cancel($order, 'system', 'offer_window_expired', null, true);
                    $expired++;
                } catch (\Throwable) {
                    // Another request may have already moved the order.
                }
            });

        return $expired;
    }

    public function assertOrderAcceptsOffers(Order $order): void
    {
        $this->expireStaleWaitingOrders();
        $order->refresh();

        if ($order->status !== OrderStatus::WaitingOffers->value) {
            throw new InvalidArgumentException('Order is not accepting offers');
        }

        if ($order->created_at && $order->created_at->lt(now()->subMinutes($this->offerWindowMinutes()))) {
            throw new InvalidArgumentException('Offer window has expired');
        }
    }

    public function submit(Order $order, Captain $captain, float $price, int $etaMinutes, ?float $distanceKm = null): Offer
    {
        if (! $captain->isApproved()) {
            throw new InvalidArgumentException('Captain not approved');
        }

        if ($captain->presence !== 'online') {
            throw new InvalidArgumentException('Captain must be online');
        }

        $service = ServiceType::tryFrom($order->service_type);
        if (! $service || $service->vehicleClass() !== $captain->vehicle_class) {
            throw new InvalidArgumentException('Vehicle class does not match this order');
        }

        $this->assertOrderAcceptsOffers($order);

        return DB::transaction(function () use ($order, $captain, $price, $etaMinutes, $distanceKm) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== OrderStatus::WaitingOffers->value) {
                throw new InvalidArgumentException('Order is not accepting offers');
            }

            $pendingExists = Offer::query()
                ->where('order_id', $locked->id)
                ->where('captain_user_id', $captain->user_id)
                ->where('status', 'pending')
                ->exists();

            if ($pendingExists) {
                throw new InvalidArgumentException('Pending offer already exists');
            }

            $offer = Offer::query()->create([
                'order_id' => $locked->id,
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

            $locked->increment('offers_count');
            $this->recomputeLowest($locked);

            $customer = User::query()->find($locked->customer_user_id);
            if ($customer) {
                $this->notifications->notifyUser(
                    $customer,
                    'عرض جديد',
                    'وصلك عرض بقيمة '.number_format($price, 2).' ر.س',
                    'offers',
                    ['order_id' => $locked->public_id, 'offer_id' => $offer->id],
                );
            }

            return $offer->refresh();
        });
    }

    public function accept(Order $order, Offer $offer, ?int $adminId = null): Assignment
    {
        if ($offer->order_id !== $order->id) {
            throw new InvalidArgumentException('Offer does not belong to order');
        }

        return DB::transaction(function () use ($order, $offer, $adminId) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedOffer = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($lockedOffer->order_id !== $locked->id) {
                throw new InvalidArgumentException('Offer does not belong to order');
            }

            if ($lockedOffer->status !== 'pending') {
                throw new InvalidArgumentException('Offer is not pending');
            }

            $this->stateMachine->assertTransition($locked->status, OrderStatus::OfferSelected);

            $previousStatus = $locked->status;
            $lockedOffer->update(['status' => 'accepted']);

            Offer::query()
                ->where('order_id', $locked->id)
                ->where('id', '!=', $lockedOffer->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);

            $locked->fill([
                'status' => OrderStatus::OfferSelected->value,
                'price_sar' => $lockedOffer->price_sar,
                'delivery_fee_sar' => $lockedOffer->price_sar,
                'accepted_at' => now(),
                'status_changed_at' => now(),
            ])->save();

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'from_status' => $previousStatus,
                'to_status' => OrderStatus::OfferSelected->value,
                'reason' => 'Offer #'.$lockedOffer->id.' accepted',
                'actor_type' => $adminId ? 'admin' : 'customer',
                'actor_id' => $adminId ?? $locked->customer_user_id,
                'created_at' => now(),
            ]);

            $assignment = Assignment::query()->create([
                'order_id' => $locked->id,
                'offer_id' => $lockedOffer->id,
                'captain_user_id' => $lockedOffer->captain_user_id,
                'status' => 'active',
                'assigned_at' => now(),
            ]);

            $this->deliveryCodes->issue($locked->fresh());

            $this->audit->log(
                action: 'offer.accept',
                entityType: 'order',
                entityId: (string) $locked->id,
                after: ['offer_id' => $lockedOffer->id, 'status' => $locked->status, 'delivery_fee_sar' => (string) $lockedOffer->price_sar],
                actorAdminId: $adminId,
            );

            $captainUser = User::query()->find($lockedOffer->captain_user_id);
            if ($captainUser) {
                $this->notifications->notifyUser(
                    $captainUser,
                    'تم قبول عرضك',
                    'قبل العميل عرضك وأصبح السعر المعتمد '.number_format((float) $lockedOffer->price_sar, 2).' ر.س',
                    'offers',
                    ['order_id' => $locked->public_id],
                );
            }

            $customer = User::query()->find($locked->customer_user_id);
            if ($customer) {
                $this->notifications->notifyUser(
                    $customer,
                    'تم قبول العرض',
                    'سعر الرحلة المعتمد هو '.number_format((float) $lockedOffer->price_sar, 2).' ر.س',
                    'orders',
                    ['order_id' => $locked->public_id],
                );
            }

            return $assignment;
        });
    }

    public function withdraw(Offer $offer): Offer
    {
        return DB::transaction(function () use ($offer) {
            $locked = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new InvalidArgumentException('Only pending offers can be withdrawn');
            }

            $locked->update(['status' => 'withdrawn']);
            $this->recomputeLowest(Order::query()->findOrFail($locked->order_id));

            return $locked->refresh();
        });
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
