<?php

namespace App\Services\Orders;

use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ServiceType;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderLocation;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Earnings\EarningService;
use App\Services\Notifications\NotificationService;
use App\Services\Pricing\PricingService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OrderService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly AuditLogger $audit,
        private readonly EarningService $earnings,
        private readonly PricingService $pricing,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extra
     */
    public function create(
        int $customerUserId,
        ServiceType $serviceType,
        array $payload,
        ?string $title = null,
        ?string $couponCode = null,
        array $extra = [],
    ): Order {
        if (! $serviceType->createsOrder()) {
            throw new InvalidArgumentException('carRental is not an orderable service');
        }

        $areaId = isset($extra['service_area_id']) ? (int) $extra['service_area_id'] : null;
        $activeRule = $this->pricing->resolveRule($areaId, $serviceType->value);
        $snapshot = $this->pricing->snapshot($activeRule);

        $locations = $this->extractLocations($payload, $extra);

        return DB::transaction(function () use ($customerUserId, $serviceType, $payload, $title, $couponCode, $extra, $areaId, $snapshot, $locations) {
            $order = Order::query()->create(array_merge([
                'customer_user_id' => $customerUserId,
                'service_type' => $serviceType->value,
                'service_area_id' => $areaId,
                'status' => OrderStatus::WaitingOffers->value,
                'title' => $title ?: $serviceType->labelAr(),
                'payload' => $payload,
                'coupon_code' => $couponCode,
                'offers_count' => 0,
                'pricing_snapshot_json' => $snapshot,
                'status_changed_at' => now(),
            ], $locations, array_intersect_key($extra, array_flip([
                'pickup_address', 'pickup_lat', 'pickup_lng',
                'delivery_address', 'delivery_lat', 'delivery_lng',
                'purchases_amount_sar', 'delivery_fee_sar', 'discount_sar', 'tax_sar',
            ]))));

            $this->recordHistory($order, null, OrderStatus::WaitingOffers->value, 'customer', $customerUserId, 'Order created');

            return $order;
        });
    }

    public function cancel(
        Order $order,
        string $actor,
        ?string $reason = null,
        ?int $adminId = null,
        bool $force = false,
    ): Order {
        $status = OrderStatus::from($order->status);

        if ($actor === 'customer' && ! $this->stateMachine->customerMayCancel($status)) {
            throw new InvalidArgumentException('Customer cannot cancel after pickup');
        }

        if (! $force) {
            $this->stateMachine->assertTransition($status, OrderStatus::Cancelled);
        } elseif (! $this->stateMachine->adminMayForce($status, OrderStatus::Cancelled)) {
            throw new InvalidArgumentException('Cannot cancel terminal order');
        }

        return DB::transaction(function () use ($order, $actor, $reason, $adminId, $force) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $status = OrderStatus::from($locked->status);

            if ($actor === 'customer' && ! $this->stateMachine->customerMayCancel($status)) {
                throw new InvalidArgumentException('Customer cannot cancel after pickup');
            }
            if (! $force) {
                $this->stateMachine->assertTransition($status, OrderStatus::Cancelled);
            } elseif (! $this->stateMachine->adminMayForce($status, OrderStatus::Cancelled)) {
                throw new InvalidArgumentException('Cannot cancel terminal order');
            }

            $before = $locked->only(['status', 'cancel_reason', 'cancelled_by_actor']);

            $locked->fill([
                'status' => OrderStatus::Cancelled->value,
                'cancel_reason' => $reason,
                'cancelled_by_actor' => $actor,
                'cancelled_at' => now(),
                'status_changed_at' => now(),
            ])->save();

            Offer::query()
                ->where('order_id', $locked->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);

            $this->recordHistory($locked, $status->value, OrderStatus::Cancelled->value, $actor, $adminId, $reason);

            $locked->loadMissing('assignment');
            if ($locked->assignment) {
                Captain::query()->where('user_id', $locked->assignment->captain_user_id)->increment('cancelled_orders_count');
                $captainUser = User::query()->find($locked->assignment->captain_user_id);
                if ($captainUser) {
                    $this->notifications->notifyUser($captainUser, 'أُلغي الطلب', 'أُلغي الطلب المعيَّن لك.', 'orders', ['order_id' => $locked->public_id]);
                }
            }

            $customer = User::query()->find($locked->customer_user_id);
            if ($customer && $actor !== 'customer') {
                $this->notifications->notifyUser($customer, 'أُلغي الطلب', 'تم إلغاء طلبك.', 'orders', ['order_id' => $locked->public_id]);
            }

            $order = $locked;

            $this->audit->log(
                action: 'order.cancel',
                entityType: 'order',
                entityId: (string) $order->id,
                before: $before,
                after: $order->only(['status', 'cancel_reason', 'cancelled_by_actor']),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $order->refresh();
        });
    }

    public function transition(Order $order, OrderStatus $to, ?int $adminId = null, ?string $reason = null, bool $force = false): Order
    {
        $from = OrderStatus::from($order->status);

        if ($force) {
            if (! $this->stateMachine->adminMayForce($from, $to)) {
                throw new InvalidArgumentException('Forced transition not allowed');
            }
        } else {
            $this->stateMachine->assertTransition($from, $to);
        }

        return DB::transaction(function () use ($order, $from, $to, $adminId, $reason, $force) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = OrderStatus::from($locked->status);
            if ($force) {
                if (! $this->stateMachine->adminMayForce($from, $to)) {
                    throw new InvalidArgumentException('Forced transition not allowed');
                }
            } else {
                $this->stateMachine->assertTransition($from, $to);
            }

            $order = $locked;
            $before = ['status' => $from->value];
            $attrs = [
                'status' => $to->value,
                'status_changed_at' => now(),
            ];

            if ($to === OrderStatus::OfferSelected) {
                $attrs['accepted_at'] = $order->accepted_at ?? now();
            }
            if ($to === OrderStatus::PickedUp) {
                $attrs['picked_up_at'] = now();
            }
            if ($to === OrderStatus::OnTheWay) {
                $attrs['on_the_way_at'] = now();
            }
            if ($to === OrderStatus::Delivered) {
                $attrs['completed_at'] = now();
            }
            if ($to === OrderStatus::Cancelled) {
                $attrs['cancelled_at'] = now();
                $attrs['cancel_reason'] = $reason;
                $attrs['cancelled_by_actor'] = $adminId ? 'admin' : 'system';
            }

            $order->fill($attrs)->save();

            $actorType = $adminId ? 'admin' : 'captain';
            $this->recordHistory($order, $from->value, $to->value, $actorType, $adminId, $reason);

            if ($to === OrderStatus::Delivered) {
                $this->earnings->accrueOnDelivery($order);
                $assignment = Assignment::query()->where('order_id', $order->id)->first();
                if ($assignment) {
                    $assignment->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                    ]);
                    Captain::query()->where('user_id', $assignment->captain_user_id)->increment('trips_count');
                }
            }

            $this->audit->log(
                action: $force ? 'order.force_status' : 'order.transition',
                entityType: 'order',
                entityId: (string) $order->id,
                before: $before,
                after: ['status' => $to->value],
                reason: $reason,
                actorAdminId: $adminId,
            );

            $customer = User::query()->find($order->customer_user_id);
            if ($customer) {
                $this->notifications->notifyUser(
                    $customer,
                    'تحديث حالة الطلب',
                    'أصبحت حالة طلبك: '.$to->labelAr(),
                    'orders',
                    ['order_id' => $order->public_id, 'status' => $to->value],
                );
            }

            return $order->refresh();
        });
    }

    public function reassign(Order $order, Captain $newCaptain, int $adminId, string $reason): Assignment
    {
        if (! $newCaptain->isApproved()) {
            throw new InvalidArgumentException('Target driver must be approved.');
        }

        if (OrderStatus::from($order->status)->isTerminal()) {
            throw new InvalidArgumentException('Cannot reassign a terminal order.');
        }

        return DB::transaction(function () use ($order, $newCaptain, $adminId, $reason) {
            $assignment = Assignment::query()->where('order_id', $order->id)->first();
            $beforeCaptain = $assignment?->captain_user_id;

            if ($assignment) {
                $assignment->update([
                    'captain_user_id' => $newCaptain->user_id,
                    'assigned_at' => now(),
                ]);
            } else {
                $offer = $order->offers()->latest('id')->first();
                $offerId = $offer?->id;
                if (! $offerId) {
                    $createdOffer = $order->offers()->create([
                        'captain_user_id' => $newCaptain->user_id,
                        'price_sar' => $order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0),
                        'eta_minutes' => 20,
                        'courier_name_snapshot' => $newCaptain->full_name,
                        'status' => 'accepted',
                    ]);
                    $offerId = $createdOffer->id;
                }

                $assignment = Assignment::query()->create([
                    'order_id' => $order->id,
                    'offer_id' => $offerId,
                    'captain_user_id' => $newCaptain->user_id,
                    'status' => 'active',
                    'assigned_at' => now(),
                ]);

                if ($order->status === OrderStatus::WaitingOffers->value) {
                    $order->update([
                        'status' => OrderStatus::OfferSelected->value,
                        'accepted_at' => now(),
                        'status_changed_at' => now(),
                    ]);
                    $this->recordHistory($order, OrderStatus::WaitingOffers->value, OrderStatus::OfferSelected->value, 'admin', $adminId, 'Admin assignment: '.$reason);
                }
            }

            $this->audit->log(
                action: 'order.reassign',
                entityType: 'order',
                entityId: (string) $order->id,
                before: ['captain_user_id' => $beforeCaptain],
                after: ['captain_user_id' => $newCaptain->user_id],
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $assignment->refresh();
        });
    }

    /**
     * Reconcile actual purchases amount against electronic payment & purchase receipts.
     */
    public function reconcilePurchases(Order $order, float $actualPurchasesSar, float $deliveryFeeSar, float $discountSar, float $taxSar, int $adminId, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $actualPurchasesSar, $deliveryFeeSar, $discountSar, $taxSar, $adminId, $notes) {
            $before = $order->only([
                'purchases_amount_sar', 'delivery_fee_sar', 'discount_sar', 'tax_sar',
                'total_paid_sar', 'reconciliation_status', 'reconciliation_diff_sar',
            ]);

            $expected = round(max(0, $actualPurchasesSar + $deliveryFeeSar + $taxSar - $discountSar), 2);
            $paid = round((float) $order->total_paid_sar, 2);
            $diff = round($paid - $expected, 2);

            $status = abs($diff) < 0.01 ? 'matched' : 'discrepancy';

            $order->fill([
                'purchases_amount_sar' => round($actualPurchasesSar, 2),
                'delivery_fee_sar' => round($deliveryFeeSar, 2),
                'price_sar' => round($deliveryFeeSar, 2),
                'discount_sar' => round($discountSar, 2),
                'tax_sar' => round($taxSar, 2),
                'reconciliation_status' => $status,
                'reconciliation_diff_sar' => $diff,
            ])->save();

            $this->audit->log(
                action: 'order.reconcile_purchases',
                entityType: 'order',
                entityId: (string) $order->id,
                before: $before,
                after: $order->only([
                    'purchases_amount_sar', 'delivery_fee_sar', 'discount_sar', 'tax_sar',
                    'total_paid_sar', 'reconciliation_status', 'reconciliation_diff_sar',
                ]),
                reason: $notes,
                actorAdminId: $adminId,
            );

            return $order->refresh();
        });
    }

    public function recordLocation(Order $order, float $lat, float $lng, ?int $captainUserId = null, ?float $heading = null, ?float $speedKmh = null): OrderLocation
    {
        return OrderLocation::query()->create([
            'order_id' => $order->id,
            'captain_user_id' => $captainUserId ?? $order->assignment?->captain_user_id,
            'lat' => $lat,
            'lng' => $lng,
            'heading' => $heading,
            'speed_kmh' => $speedKmh,
            'recorded_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function recordCaptainLocation(
        Order $order,
        int $captainUserId,
        float $lat,
        float $lng,
        ?float $heading = null,
        ?float $speedKmh = null,
        ?\DateTimeInterface $recordedAt = null,
    ): OrderLocation {
        $order->loadMissing('assignment');
        if (! $order->assignment || (int) $order->assignment->captain_user_id !== $captainUserId) {
            throw new InvalidArgumentException('Not your assignment');
        }

        $status = OrderStatus::from($order->status);
        if ($status->isTerminal() || $status === OrderStatus::WaitingOffers) {
            throw new InvalidArgumentException('Location updates are not allowed for this order status');
        }

        $at = $recordedAt ? \Carbon\Carbon::parse($recordedAt) : now();
        if ($at->gt(now()->addSeconds(30))) {
            throw new InvalidArgumentException('Location timestamp is in the future');
        }

        $maxAge = (int) config('zahab.location_max_age_seconds', 120);
        if ($at->lt(now()->subSeconds($maxAge))) {
            throw new InvalidArgumentException('Location update is too old');
        }

        $latest = OrderLocation::query()
            ->where('order_id', $order->id)
            ->orderByDesc('recorded_at')
            ->first();

        if ($latest && $latest->recorded_at && $at->lte($latest->recorded_at)) {
            throw new InvalidArgumentException('Stale location update');
        }

        $minInterval = (int) config('zahab.location_min_interval_seconds', 5);
        if ($latest && $latest->recorded_at && $latest->recorded_at->gt(now()->subSeconds($minInterval))) {
            $latest->fill([
                'lat' => $lat,
                'lng' => $lng,
                'heading' => $heading,
                'speed_kmh' => $speedKmh,
                'recorded_at' => $at,
            ])->save();

            return $latest->refresh();
        }

        return OrderLocation::query()->create([
            'order_id' => $order->id,
            'captain_user_id' => $captainUserId,
            'lat' => $lat,
            'lng' => $lng,
            'heading' => $heading,
            'speed_kmh' => $speedKmh,
            'recorded_at' => $at,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function extractLocations(array $payload, array $extra): array
    {
        $pick = function (array $keys) use ($payload, $extra): mixed {
            foreach ($keys as $key) {
                if (array_key_exists($key, $extra) && $extra[$key] !== null && $extra[$key] !== '') {
                    return $extra[$key];
                }
                if (array_key_exists($key, $payload) && $payload[$key] !== null && $payload[$key] !== '') {
                    return $payload[$key];
                }
            }

            return null;
        };

        return array_filter([
            'pickup_address' => $pick(['pickup_address', 'from_address', 'store_address']),
            'pickup_lat' => $pick(['pickup_lat', 'from_lat']),
            'pickup_lng' => $pick(['pickup_lng', 'from_lng']),
            'delivery_address' => $pick(['delivery_address', 'to_address', 'dropoff_address']),
            'delivery_lat' => $pick(['delivery_lat', 'to_lat', 'dropoff_lat']),
            'delivery_lng' => $pick(['delivery_lng', 'to_lng', 'dropoff_lng']),
        ], fn ($value) => $value !== null);
    }

    public function recordHistory(Order $order, ?string $from, string $to, string $actorType, ?int $actorId, ?string $reason = null): void
    {
        OrderStatusHistory::query()->create([
            'order_id' => $order->id,
            'from_status' => $from,
            'to_status' => $to,
            'reason' => $reason,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'created_at' => now(),
        ]);
    }
}
