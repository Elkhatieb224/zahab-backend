<?php

namespace App\Services\Orders;

use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ServiceType;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Order;
use App\Models\OrderLocation;
use App\Models\OrderSearchAttempt;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dispatch\CaptainLocations;
use App\Services\Dispatch\CaptainSlots;
use App\Services\Dispatch\OrderDispatchService;
use App\Services\Earnings\EarningService;
use App\Services\Notifications\NotificationService;
use App\Services\Pricing\ExtraPlaceFee;
use App\Services\Pricing\PricingService;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class OrderService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly AuditLogger $audit,
        private readonly EarningService $earnings,
        private readonly PricingService $pricing,
        private readonly ExtraPlaceFee $extraPlaceFee,
        private readonly NotificationService $notifications,
        private readonly OrderDispatchService $dispatch,
        private readonly CaptainSlots $slots,
        private readonly CaptainLocations $captainLocations,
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

        $payload = $this->orderedStorePayload($serviceType, $payload);
        $locations = $this->checkedLocations(
            $serviceType,
            $this->withStorePlaces($serviceType, $payload, $this->extractLocations($payload, $extra)),
        );

        $areaId = isset($extra['service_area_id']) ? (int) $extra['service_area_id'] : null;
        if ($areaId === null) {
            $areaId = $this->pricing->areaIdForPoint(
                $locations['delivery_lat'] ?? $locations['pickup_lat'] ?? null,
                $locations['delivery_lng'] ?? $locations['pickup_lng'] ?? null,
            );
        }
        $probe = new Order([
            'service_type' => $serviceType->value,
            'service_area_id' => $areaId,
            'pickup_lat' => $locations['pickup_lat'] ?? null,
            'pickup_lng' => $locations['pickup_lng'] ?? null,
            'delivery_lat' => $locations['delivery_lat'] ?? null,
            'delivery_lng' => $locations['delivery_lng'] ?? null,
            'payload' => $payload,
        ]);
        $snapshot = $this->pricing->snapshot($this->pricing->resolveRuleForOrder($probe, now()));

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
                'extra_places_fee_sar' => $serviceType === ServiceType::StoreOrder
                    ? $this->extraPlaceFee->forPayload($payload)
                    : 0,
                'status_changed_at' => now(),
            ], $locations, array_intersect_key($extra, array_flip([
                'pickup_address', 'pickup_lat', 'pickup_lng',
                'delivery_address', 'delivery_lat', 'delivery_lng',
                'purchases_amount_sar', 'delivery_fee_sar', 'discount_sar', 'tax_sar',
            ]))));

            $this->recordHistory($order, null, OrderStatus::WaitingOffers->value, 'customer', $customerUserId, 'Order created');
            $order = $this->pricing->freezeQuote($order);
            $this->dispatch->start($order);

            return $order;
        });
    }

    public function cancel(
        Order $order,
        string $actor,
        ?string $reason = null,
        ?int $adminId = null,
        bool $force = false,
        ?int $actorUserId = null,
        ?string $note = null,
    ): Order {
        $holderId = $this->slots->holderOf($order->id);

        return DB::transaction(function () use ($order, $actor, $reason, $adminId, $force, $actorUserId, $note, $holderId) {
            $locked = $this->slots->lockOrder($order->id, $holderId);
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
            $holder = $this->openAssignment($locked);

            $locked->fill([
                'status' => OrderStatus::Cancelled->value,
                // The column holds 64 characters; a longer admin text is kept whole in the note.
                'cancel_reason' => $reason === null ? null : mb_substr($reason, 0, 64),
                'cancel_note' => $note ?? (mb_strlen((string) $reason) > 64 ? $reason : null),
                'cancelled_by_actor' => $actor,
                'cancelled_by_user_id' => $actorUserId,
                'cancelled_at' => now(),
                'status_changed_at' => now(),
            ])->save();

            $this->dispatch->stop($locked, OrderSearchAttempt::CANCELLED, "{$actor}_cancelled");
            $this->dispatch->closeOffers($locked, 'rejected', 'order_cancelled');
            $this->recordHistory($locked, $status->value, OrderStatus::Cancelled->value, $actor, $adminId ?? $actorUserId, $note ? "{$reason}: {$note}" : $reason);

            if ($holder) {
                Captain::query()->where('user_id', $holder->captain_user_id)->increment('cancelled_orders_count');
                $captainUser = User::query()->find($holder->captain_user_id);
                if ($captainUser && $actor !== 'captain') {
                    [$title, $body] = $holder->status === 'queued'
                        ? ['أُلغي طلبك القادم', 'أُلغي الطلب القادم، وطلبك الحالي مستمر كما هو.']
                        : ['أُلغي الطلب', 'أُلغي الطلب المعيَّن لك.'];
                    $this->notifications->notifyUser($captainUser, $title, $body, 'orders', ['order_id' => $locked->public_id]);
                }
            }

            $customer = User::query()->find($locked->customer_user_id);
            if ($customer && $actor !== 'customer') {
                $this->notifications->notifyUser($customer, 'أُلغي الطلب', self::cancelMessage($locked) ?? 'تم إلغاء طلبك.', 'orders', ['order_id' => $locked->public_id]);
            }

            // Last, because it can start the captain's queued order.
            $this->slots->release($locked, 'cancelled');

            $this->audit->log(
                action: 'order.cancel',
                entityType: 'order',
                entityId: (string) $locked->id,
                before: $before,
                after: $locked->only(['status', 'cancel_reason', 'cancel_note', 'cancelled_by_actor', 'cancelled_by_user_id']),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $locked->refresh();
        }, 3);
    }

    /**
     * Captains may drop their next order, but not the one they are working on.
     */
    public function cancelQueued(Order $order, int $captainUserId, string $reason, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $captainUserId, $reason, $note) {
            $locked = $this->slots->lockOrder($order->id, $captainUserId);
            $holder = $this->openAssignment($locked);

            if ((int) $holder?->captain_user_id !== $captainUserId) {
                throw new InvalidArgumentException('Not your assignment');
            }
            if ($holder->status !== 'queued') {
                throw new InvalidArgumentException('بدأ تنفيذ هذا الطلب، تواصل مع الدعم لإلغائه');
            }

            return $this->cancel($locked, 'captain', $reason, null, false, $captainUserId, $note);
        }, 3);
    }

    /**
     * After the customer accepts, the assigned captain may cancel with a reason.
     * The reason is stored on the order for the admin panel.
     */
    public function cancelAssigned(Order $order, int $captainUserId, string $reason, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $captainUserId, $reason, $note) {
            $locked = $this->slots->lockOrder($order->id, $captainUserId);
            $holder = $this->openAssignment($locked);

            if ((int) $holder?->captain_user_id !== $captainUserId) {
                throw new InvalidArgumentException('Not your assignment');
            }
            if (! in_array($locked->status, ['offerSelected', 'pickedUp', 'onTheWay'], true)) {
                throw new InvalidArgumentException('لا يمكن إلغاء هذا الطلب في حالته الحالية');
            }

            return $this->cancel($locked, 'captain', $reason, null, false, $captainUserId, $note);
        }, 3);
    }

    /**
     * What the customer reads when an order ended without being cancelled by them.
     */
    public static function cancelMessage(Order $order): ?string
    {
        if ($order->status !== OrderStatus::Cancelled->value) {
            return null;
        }
        if ($order->cancelled_by_actor === 'captain') {
            return 'اعتذر السائق عن تنفيذ طلبك، يمكنك إعادة إرسال الطلب';
        }

        return match ($order->cancel_reason) {
            OrderSearchAttempt::NO_DRIVERS => 'لا يوجد سائقون متاحون بالقرب منك حاليًا',
            OrderSearchAttempt::NO_OFFERS => 'لم يتقدم أي سائق بعرض على طلبك',
            OrderSearchAttempt::OFFERS_EXPIRED, 'offer_window_expired' => 'انتهت مهلة البحث قبل اختيار عرض',
            default => null,
        };
    }

    public function transition(Order $order, OrderStatus $to, ?int $adminId = null, ?string $reason = null, bool $force = false, ?int $actorUserId = null): Order
    {
        if ($to === OrderStatus::Cancelled) {
            return $this->cancel($order, $adminId ? 'admin' : 'system', $reason, $adminId, $force);
        }

        $holderId = $this->slots->holderOf($order->id);

        return DB::transaction(function () use ($order, $to, $adminId, $reason, $force, $actorUserId, $holderId) {
            $order = $this->slots->lockOrder($order->id, $holderId);
            $from = OrderStatus::from($order->status);
            if ($force) {
                if (! $this->stateMachine->adminMayForce($from, $to)) {
                    throw new InvalidArgumentException('Forced transition not allowed');
                }
            } else {
                $this->stateMachine->assertTransition($from, $to);
            }

            $holder = $this->openAssignment($order);
            if ($holder?->status === 'queued' && $to !== OrderStatus::WaitingOffers) {
                throw new InvalidArgumentException('هذا الطلب قادم، ويبدأ تلقائيًا بعد إنهاء الطلب الحالي');
            }
            if (! $force && $to === OrderStatus::PickedUp) {
                $this->assertStorePlacesCollected($order);
            }
            // The captain who asked may have been replaced while this request was waiting.
            if ($actorUserId !== null && (int) $holder?->captain_user_id !== $actorUserId) {
                throw new InvalidArgumentException('Not your assignment');
            }

            $before = ['status' => $from->value];
            $attrs = [
                'status' => $to->value,
                'status_changed_at' => now(),
            ];

            if ($to === OrderStatus::WaitingOffers) {
                $attrs += ['accepted_at' => null, 'price_sar' => null, 'delivery_fee_sar' => 0, 'offers_count' => 0];
            }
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

            $order->fill($attrs)->save();

            $actorType = $adminId ? 'admin' : 'captain';
            $this->recordHistory($order, $from->value, $to->value, $actorType, $adminId ?? $actorUserId, $reason);

            if ($from === OrderStatus::WaitingOffers) {
                $this->dispatch->stop($order, OrderSearchAttempt::CANCELLED, 'admin_forced_status');
                $this->dispatch->closeOffers($order, 'rejected', 'admin_forced_status');
            }
            if ($to === OrderStatus::WaitingOffers) {
                $this->slots->release($order, 'cancelled');
                $this->dispatch->start($order);
            }
            if ($to === OrderStatus::Delivered) {
                $this->earnings->accrueOnDelivery($order);
                if ($holder) {
                    Captain::query()->where('user_id', $holder->captain_user_id)->increment('trips_count');
                    $this->slots->release($order, 'completed');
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
        }, 3);
    }

    public function reassign(Order $order, Captain $newCaptain, int $adminId, string $reason): Assignment
    {
        if (! $newCaptain->isApproved()) {
            throw new InvalidArgumentException('Target driver must be approved.');
        }

        $holderId = $this->slots->holderOf($order->id);

        return DB::transaction(function () use ($order, $newCaptain, $adminId, $reason, $holderId) {
            $newCaptainId = (int) $newCaptain->user_id;
            $order = $this->slots->lockOrder($order->id, $holderId, $newCaptainId);
            if (OrderStatus::from($order->status)->isTerminal()) {
                throw new InvalidArgumentException('Cannot reassign a terminal order.');
            }

            $current = $this->openAssignment($order);
            $previousId = $current ? (int) $current->captain_user_id : null;
            $offerId = $current?->offer_id ?? $order->offers()->latest('id')->value('id') ?? $order->offers()->create([
                'captain_user_id' => $newCaptainId,
                'price_sar' => $order->delivery_fee_sar > 0 ? $order->delivery_fee_sar : ($order->price_sar ?? 0),
                'eta_minutes' => 20,
                'courier_name_snapshot' => $newCaptain->full_name,
                'status' => 'accepted',
            ])->id;

            if ($order->status === OrderStatus::WaitingOffers->value) {
                $order->update([
                    'status' => OrderStatus::OfferSelected->value,
                    'accepted_at' => now(),
                    'status_changed_at' => now(),
                ]);
                $this->dispatch->stop($order, OrderSearchAttempt::ACCEPTED, 'admin_assigned');
                $this->dispatch->closeOffers($order, 'rejected', 'admin_assigned');
                $this->recordHistory($order, OrderStatus::WaitingOffers->value, OrderStatus::OfferSelected->value, 'admin', $adminId, 'Admin assignment: '.$reason);
            }

            $assignment = $this->slots->transfer($order, $this->slots->lock($newCaptainId), (int) $offerId);

            $this->audit->log(
                action: 'order.reassign',
                entityType: 'order',
                entityId: (string) $order->id,
                before: ['captain_user_id' => $previousId],
                after: ['captain_user_id' => $newCaptainId],
                reason: $reason,
                actorAdminId: $adminId,
            );

            if ($previousId !== $newCaptainId) {
                $data = ['order_id' => $order->public_id];
                if ($newUser = User::query()->find($newCaptainId)) {
                    $this->notifications->notifyUser($newUser, 'أُسند إليك طلب', 'أسندت الإدارة طلبًا إليك.', 'orders', $data);
                }
                if ($previousId && $previousUser = User::query()->find($previousId)) {
                    $this->notifications->notifyUser($previousUser, 'نُقل الطلب', 'نقلت الإدارة الطلب إلى سائق آخر.', 'orders', $data);
                }
            }

            return $assignment->refresh();
        }, 3);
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

            $expected = round(max(0, $actualPurchasesSar + $deliveryFeeSar + $this->extraPlaceFee->forOrder($order) + app(\App\Services\Pricing\CustomerOfferQuote::class)->operationalFee($order) + $taxSar - $discountSar), 2);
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

    /**
     * Admin correction of the assigned captain's position.
     */
    public function recordLocation(Order $order, float $lat, float $lng): OrderLocation
    {
        $captainId = $this->slots->holderOf($order->id)
            ?? throw new InvalidArgumentException('لا يوجد سائق معيّن لهذا الطلب');

        return $this->captainLocations->updateForOrder($order, $captainId, $lat, $lng);
    }

    private function assertStorePlacesCollected(Order $order): void
    {
        if ($order->service_type !== 'storeOrder') {
            return;
        }
        $payload = is_array($order->payload) ? $order->payload : [];
        $categories = array_values(array_unique(array_map(
            'strval',
            is_array($payload['categories'] ?? null) ? $payload['categories'] : [],
        )));
        if (count($categories) < 2) {
            return;
        }
        $collected = array_map(
            'strval',
            is_array($payload['collected_places'] ?? null) ? $payload['collected_places'] : [],
        );
        foreach ($categories as $category) {
            if (! in_array($category, $collected, true)) {
                throw new InvalidArgumentException('استلم من كل الأماكن أولاً');
            }
        }
    }

    private function openAssignment(Order $order): ?Assignment
    {
        return Assignment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', ['active', 'queued'])
            ->lockForUpdate()
            ->first();
    }

    /**
     * A store order may name a map point for each place. The first place becomes the pickup
     * so the trip distance and the suggested captain price follow that route.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $locations
     * @return array<string, mixed>
     */
    /**
     * Store pickup stops follow the category order saved on the order.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function orderedStorePayload(ServiceType $type, array $payload): array
    {
        if ($type !== ServiceType::StoreOrder) {
            return $payload;
        }

        $categories = $payload['categories'] ?? null;
        $places = $payload['places'] ?? null;
        if (! is_array($categories) || ! is_array($places) || $categories === []) {
            return $payload;
        }

        $byCategory = [];
        foreach ($places as $place) {
            if (is_array($place) && isset($place['category'])) {
                $byCategory[(string) $place['category']] = $place;
            }
        }

        $ordered = [];
        foreach ($categories as $category) {
            if (isset($byCategory[(string) $category])) {
                $ordered[] = $byCategory[(string) $category];
            }
        }
        if ($ordered !== []) {
            $payload['places'] = $ordered;
        }

        return $payload;
    }

    private function withStorePlaces(ServiceType $type, array $payload, array $locations): array
    {
        if ($type !== ServiceType::StoreOrder) {
            return $locations;
        }

        $places = $payload['places'] ?? null;
        if (! is_array($places) || $places === []) {
            return $locations;
        }

        $errors = [];
        $first = null;
        foreach (array_values($places) as $index => $place) {
            if (! is_array($place)) {
                $errors["places.$index"] = 'حدد موقع كل مكان على الخريطة';
                continue;
            }
            $address = trim((string) ($place['address'] ?? ''));
            if ($address === '' || ! Geo::isValid($place['lat'] ?? null, $place['lng'] ?? null)) {
                $errors["places.$index"] = 'حدد موقع كل مكان على الخريطة';
                continue;
            }
            $first ??= [
                'pickup_address' => $address,
                'pickup_lat' => (float) $place['lat'],
                'pickup_lng' => (float) $place['lng'],
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($first !== null && ! Geo::isValid($locations['pickup_lat'] ?? null, $locations['pickup_lng'] ?? null)) {
            return array_merge($locations, $first);
        }

        return $locations;
    }

    /**
     * Every order needs a delivery point and car trips need both. An item order may leave the pickup
     * to the captain, but a pickup that is given must be complete.
     *
     * @param  array<string, mixed>  $locations
     * @return array<string, mixed>
     */
    private function checkedLocations(ServiceType $type, array $locations): array
    {
        $needsPickup = in_array($type, [ServiceType::CarPeople, ServiceType::CarGoods], true)
            || ($type === ServiceType::DeliverItem && trim((string) ($locations['pickup_address'] ?? '')) !== '');
        $errors = [];

        foreach (['pickup' => 'الاستلام', 'delivery' => 'التوصيل'] as $side => $label) {
            $lat = $locations["{$side}_lat"] ?? null;
            $lng = $locations["{$side}_lng"] ?? null;
            $isRequired = $side === 'delivery' || $needsPickup;

            if (($isRequired || $lat !== null || $lng !== null) && ! Geo::isValid($lat, $lng)) {
                $errors["{$side}_lat"] = "حدد موقع {$label} على الخريطة";
            }
            if ($isRequired && trim((string) ($locations["{$side}_address"] ?? '')) === '') {
                $errors["{$side}_address"] = "اكتب عنوان {$label}";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $locations;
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
