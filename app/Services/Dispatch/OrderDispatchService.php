<?php

namespace App\Services\Dispatch;

use App\Enums\OrderStatus;
use App\Enums\ServiceType;
use App\Jobs\AdvanceSearchJob;
use App\Jobs\ExpireSearchJob;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderSearchAttempt;
use App\Models\OrderSearchRecipient;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationService;
use App\Services\Orders\OrderService;
use App\Support\Geo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Finds nearby captains for an order in widening stages, and ends the search on time.
 *
 * Delayed jobs drive the stages. The scheduler repeats the same calls every minute,
 * and each step is checked under a lock, so running one twice changes nothing.
 */
class OrderDispatchService
{
    /** Cancellations the customer did not ask for, so the order can be sent again. */
    public const RESENDABLE_REASONS = [
        OrderSearchAttempt::NO_DRIVERS,
        OrderSearchAttempt::NO_OFFERS,
        OrderSearchAttempt::OFFERS_EXPIRED,
        'offer_window_expired', // orders closed before attempts existed
    ];

    private const BATCH = 100;

    public function __construct(
        private readonly DispatchSettings $settings,
        private readonly CaptainAvailability $availability,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Opens an attempt. Runs inside the transaction that puts the order in waitingOffers.
     */
    public function start(Order $order): OrderSearchAttempt
    {
        $settings = $this->settings->all();
        [$lat, $lng] = $this->center($order);

        $attempt = OrderSearchAttempt::query()->create([
            'order_id' => $order->id,
            'attempt_no' => 1 + (int) OrderSearchAttempt::query()->where('order_id', $order->id)->max('attempt_no'),
            'open_order_id' => $order->id,
            'status' => OrderSearchAttempt::SEARCHING,
            'center_lat' => $lat,
            'center_lng' => $lng,
            'initial_radius_km' => $settings['dispatch.initial_radius_km'],
            'max_radius_km' => $settings['dispatch.max_radius_km'],
            'radius_step_km' => $settings['dispatch.radius_step_km'],
            'stage_seconds' => $settings['dispatch.stage_seconds'],
            'expansion_enabled' => $settings['dispatch.expansion_enabled'],
            'current_radius_km' => $settings['dispatch.initial_radius_km'],
            'stage' => 0,
            'started_at' => now(),
            'next_stage_at' => now(),
            'expires_at' => now()->addMinutes((int) $settings['offer_window_minutes']),
        ]);

        AdvanceSearchJob::dispatch($attempt->id)->afterCommit();
        ExpireSearchJob::dispatch($attempt->id)->delay($attempt->expires_at)->afterCommit();

        return $attempt;
    }

    /**
     * Runs the next stage when it is due: widens the circle, then sends to captains who qualify only now.
     */
    public function advance(int $attemptId): void
    {
        $orderId = $this->orderIdOf($attemptId);

        DB::transaction(function () use ($attemptId, $orderId) {
            [$order, $attempt] = $this->lockAttempt($orderId, $attemptId);
            if (! $attempt->isSearching() || $order->status !== OrderStatus::WaitingOffers->value) {
                return;
            }
            if ($attempt->hasEnded() || $attempt->next_stage_at?->isFuture()) {
                return;
            }

            // The first offer means the search worked, so the circle stops growing.
            $mayWiden = $attempt->stage > 0
                && $attempt->expansion_enabled
                && ! $attempt->offers()->where('status', 'pending')->exists();
            $attempt->update([
                'stage' => $attempt->stage + 1,
                'current_radius_km' => $mayWiden
                    ? min($attempt->max_radius_km, $attempt->current_radius_km + $attempt->radius_step_km)
                    : $attempt->current_radius_km,
                'next_stage_at' => now()->addSeconds($attempt->stage_seconds),
            ]);

            $this->sendToNewCaptains($order, $attempt);

            if ($attempt->next_stage_at->lt($attempt->expires_at)) {
                AdvanceSearchJob::dispatch($attempt->id)->delay($attempt->next_stage_at)->afterCommit();
            }
        }, 3);
    }

    /**
     * Ends an overdue attempt and cancels its order. Does nothing when an offer was accepted first.
     */
    public function expire(int $attemptId): bool
    {
        $orderId = $this->orderIdOf($attemptId);

        return DB::transaction(function () use ($attemptId, $orderId) {
            [$order, $attempt] = $this->lockAttempt($orderId, $attemptId);
            if (! $attempt->isSearching() || ! $attempt->hasEnded()) {
                return false;
            }
            if ($order->status !== OrderStatus::WaitingOffers->value) {
                $this->finish($attempt, OrderSearchAttempt::CANCELLED, 'order_moved');

                return false;
            }

            $reason = match (true) {
                $attempt->offers()->exists() => OrderSearchAttempt::OFFERS_EXPIRED,
                $attempt->recipients()->exists() => OrderSearchAttempt::NO_OFFERS,
                default => OrderSearchAttempt::NO_DRIVERS,
            };
            $this->closeOffers($order, 'expired', $reason);
            $this->finish($attempt, OrderSearchAttempt::EXPIRED, $reason);
            app(OrderService::class)->cancel($order, 'system', $reason, null, true);

            return true;
        }, 3);
    }

    /**
     * Backup for lost or late jobs.
     *
     * @return int number of orders that ended
     */
    public function processDue(): int
    {
        $this->adoptOrdersWithoutAttempt();
        $searching = fn () => OrderSearchAttempt::query()->where('status', OrderSearchAttempt::SEARCHING);

        $expired = 0;
        foreach ($searching()->where('expires_at', '<=', now())->orderBy('expires_at')->limit(self::BATCH)->pluck('id') as $id) {
            $expired += (int) $this->guarded(fn () => $this->expire($id), $id);
        }
        foreach ($searching()->where('expires_at', '>', now())->where('next_stage_at', '<=', now())->orderBy('next_stage_at')->limit(self::BATCH)->pluck('id') as $id) {
            $this->guarded(fn () => $this->advance($id), $id);
        }

        return $expired;
    }

    /**
     * Ends the order's search if its time is over, so a reader never sees an overdue order as open.
     */
    public function settle(Order $order): void
    {
        $attemptId = OrderSearchAttempt::query()
            ->where('open_order_id', $order->id)
            ->where('expires_at', '<=', now())
            ->value('id');
        if ($attemptId) {
            $this->expire($attemptId);
        }
    }

    public function settleForCustomer(int $customerUserId): void
    {
        OrderSearchAttempt::query()
            ->where('status', OrderSearchAttempt::SEARCHING)
            ->where('expires_at', '<=', now())
            ->whereHas('order', fn ($q) => $q->where('customer_user_id', $customerUserId))
            ->pluck('id')
            ->each(fn (int $id) => $this->guarded(fn () => $this->expire($id), $id));

        $this->closeAbandonedSearches($customerUserId);
    }

    /**
     * Waiting orders whose search window ended without an open attempt must leave the current list.
     */
    private function closeAbandonedSearches(int $customerUserId): void
    {
        $window = (int) $this->settings->all()['offer_window_minutes'];
        $orders = Order::query()
            ->where('customer_user_id', $customerUserId)
            ->whereIn('status', [OrderStatus::WaitingOffers->value, 'waiting_offers'])
            ->where('created_at', '<=', now()->subMinutes($window))
            ->whereDoesntHave('searchAttempts', function ($query) {
                $query->where('status', OrderSearchAttempt::SEARCHING)
                    ->where('expires_at', '>', now());
            })
            ->limit(self::BATCH)
            ->get();

        foreach ($orders as $order) {
            $this->guarded(function () use ($order): void {
                if ($order->status === 'waiting_offers') {
                    $order->forceFill(['status' => OrderStatus::WaitingOffers->value])->save();
                }
                $fresh = $order->fresh();
                if ($fresh?->status !== OrderStatus::WaitingOffers->value) {
                    return;
                }
                $open = OrderSearchAttempt::query()
                    ->where('open_order_id', $fresh->id)
                    ->where('status', OrderSearchAttempt::SEARCHING)
                    ->where('expires_at', '>', now())
                    ->exists();
                if ($open) {
                    return;
                }
                app(OrderService::class)->cancel($fresh, 'system', OrderSearchAttempt::NO_OFFERS, null, true);
            }, (int) $order->id);
        }
    }

    /**
     * Whether an unassigned captain may open this order's details.
     */
    public function mayView(Order $order, Captain $captain): bool
    {
        if ($order->status !== OrderStatus::WaitingOffers->value || ! $captain->isApproved()
            || ! in_array($order->service_type, self::serviceTypesFor((string) $captain->vehicle_class), true)) {
            return false;
        }

        $received = OrderSearchRecipient::query()
            ->where('captain_user_id', $captain->user_id)
            ->whereIn('attempt_id', OrderSearchAttempt::query()->where('open_order_id', $order->id)->select('id'))
            ->exists();
        if ($received) {
            return true;
        }

        try {
            $this->assertMayBid($order, $captain);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /**
     * Starts a new attempt for an order that ended without a captain.
     */
    public function resend(Order $order, int $customerUserId): Order
    {
        return DB::transaction(function () use ($order, $customerUserId) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->customer_user_id !== $customerUserId) {
                throw new InvalidArgumentException('Not your order');
            }
            // A second tap finds the search already running.
            if ($locked->status === OrderStatus::WaitingOffers->value) {
                return $locked;
            }
            if (! self::canResend($locked)) {
                throw new InvalidArgumentException('لا يمكن إعادة إرسال هذا الطلب');
            }

            $from = $locked->status;
            $locked->forceFill([
                'status' => OrderStatus::WaitingOffers->value,
                'status_changed_at' => now(),
                'price_sar' => null,
                'delivery_fee_sar' => 0,
                'offers_count' => 0,
                'accepted_at' => null,
                'cancelled_at' => null,
                'cancel_reason' => null,
                'cancel_note' => null,
                'cancelled_by_actor' => null,
                'cancelled_by_user_id' => null,
                'delivery_code_hash' => null,
                'delivery_code_cipher' => null,
                'delivery_code_expires_at' => null,
                'delivery_code_attempts' => 0,
                'delivery_verification_result' => null,
            ])->save();

            $attempt = $this->start($locked);
            app(OrderService::class)->recordHistory($locked, $from, $locked->status, 'customer', $customerUserId, "Search attempt #{$attempt->attempt_no}");
            $this->audit->log(
                action: 'order.resend',
                entityType: 'order',
                entityId: (string) $locked->id,
                after: ['attempt_id' => $attempt->id, 'attempt_no' => $attempt->attempt_no],
            );

            return $locked->refresh();
        }, 3);
    }

    public static function canResend(Order $order): bool
    {
        $endedWithoutCaptain = in_array($order->cancel_reason, self::RESENDABLE_REASONS, true)
            || $order->cancelled_by_actor === 'captain';

        // A paid order needs a refund decision first.
        return $order->status === OrderStatus::Cancelled->value
            && $endedWithoutCaptain
            && (float) $order->total_paid_sar <= 0;
    }

    /**
     * Stops the search because the order was accepted, assigned or cancelled. Runs in the caller's transaction.
     */
    public function stop(Order $order, string $status, string $reason): void
    {
        $attempt = OrderSearchAttempt::query()->where('open_order_id', $order->id)->lockForUpdate()->first();
        if ($attempt) {
            $this->finish($attempt, $status, $reason);
        }
    }

    /**
     * Open orders this captain may bid on now, nearest first, with the distance on each order.
     *
     * @return Collection<int, Order>
     */
    public function ordersFor(Captain $captain): Collection
    {
        if ($this->availability->blockingReason($captain) !== null) {
            return collect();
        }

        $lat = (float) $captain->last_lat;
        $lng = (float) $captain->last_lng;
        $widest = (int) OrderSearchAttempt::query()->where('status', OrderSearchAttempt::SEARCHING)->max('current_radius_km');
        if ($widest === 0) {
            return collect();
        }
        $box = Geo::boundingBox($lat, $lng, $widest);

        $attempts = OrderSearchAttempt::query()
            ->with('order')
            ->where('status', OrderSearchAttempt::SEARCHING)
            ->where('expires_at', '>', now())
            ->whereBetween('center_lat', [$box['min_lat'], $box['max_lat']])
            ->whereBetween('center_lng', [$box['min_lng'], $box['max_lng']])
            ->whereHas('order', fn ($q) => $q
                ->where('status', OrderStatus::WaitingOffers->value)
                ->whereIn('service_type', self::serviceTypesFor((string) $captain->vehicle_class)))
            ->get()
            ->each(fn (OrderSearchAttempt $a) => $a->setAttribute('distance_km', Geo::distanceKm($lat, $lng, $a->center_lat, $a->center_lng)))
            ->filter(fn (OrderSearchAttempt $a) => $a->distance_km <= $a->current_radius_km)
            ->sortBy('distance_km')
            ->values();

        return $attempts->map(function (OrderSearchAttempt $attempt): Order {
            $order = $attempt->order;
            $order->setAttribute('bid_distance_km', round($attempt->distance_km, 2));
            $order->setAttribute('bid_expires_at', $attempt->expires_at);
            $order->setAttribute('bid_attempt', $attempt);

            return $order;
        });
    }

    /**
     * Records captains who found an order by opening the list, so the search does not push it to them again.
     *
     * @param  Collection<int, Order>  $orders
     */
    public function markListed(Captain $captain, Collection $orders): void
    {
        $rows = $orders->map(fn (Order $order) => $this->recipientRow(
            $order->bid_attempt, (int) $captain->user_id, (float) $order->bid_distance_km, 'list',
        ))->all();
        if ($rows !== []) {
            OrderSearchRecipient::query()->insertOrIgnore($rows);
        }
    }

    /**
     * Checks every bidding rule and returns the open attempt with the captain's distance.
     *
     * @return array{0: OrderSearchAttempt, 1: float}
     */
    public function assertMayBid(Order $order, Captain $captain): array
    {
        if ($reason = $this->availability->blockingReason($captain)) {
            throw new InvalidArgumentException($this->availability->message($reason));
        }
        if (! in_array($order->service_type, self::serviceTypesFor((string) $captain->vehicle_class), true)) {
            throw new InvalidArgumentException('نوع مركبتك لا يناسب هذا الطلب');
        }

        $attempt = OrderSearchAttempt::query()->where('open_order_id', $order->id)->first();
        if ($order->status !== OrderStatus::WaitingOffers->value || ! $attempt || $attempt->hasEnded()) {
            throw new InvalidArgumentException('الطلب لم يعد يستقبل عروضًا');
        }
        if (! $attempt->hasCenter()) {
            throw new InvalidArgumentException('موقع الطلب غير محدد');
        }

        $distance = Geo::distanceKm((float) $captain->last_lat, (float) $captain->last_lng, $attempt->center_lat, $attempt->center_lng);
        if ($distance > $attempt->current_radius_km) {
            throw new InvalidArgumentException('الطلب خارج نطاقك الحالي');
        }

        return [$attempt, round($distance, 2)];
    }

    public function markOffered(OrderSearchAttempt $attempt, int $captainUserId, float $distanceKm): void
    {
        OrderSearchRecipient::query()->insertOrIgnore([$this->recipientRow($attempt, $captainUserId, $distanceKm, 'list')]);
        OrderSearchRecipient::query()
            ->where('attempt_id', $attempt->id)
            ->where('captain_user_id', $captainUserId)
            ->update(['status' => 'offered', 'updated_at' => now()]);
    }

    public function closeOffers(Order $order, string $status, string $reason): void
    {
        Offer::query()
            ->where('order_id', $order->id)
            ->where('status', 'pending')
            ->update(['status' => $status, 'closed_reason' => $reason, 'closed_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @return list<string>
     */
    public static function serviceTypesFor(string $vehicleClass): array
    {
        return array_values(array_map(
            fn (ServiceType $type) => $type->value,
            array_filter(
                ServiceType::orderable(),
                // A car can take every order. A bike takes every order except car trips.
                fn (ServiceType $type) => $vehicleClass === 'car' || $type->vehicleClass() !== 'car',
            ),
        ));
    }

    /**
     * @return list<string>
     */
    public static function vehicleClassesFor(string $serviceType): array
    {
        $type = ServiceType::tryFrom($serviceType);

        return $type?->vehicleClass() === 'car' ? ['car'] : ['bike', 'car'];
    }

    private function sendToNewCaptains(Order $order, OrderSearchAttempt $attempt): void
    {
        $type = ServiceType::tryFrom($order->service_type);
        if (! $type || ! $attempt->hasCenter()) {
            return;
        }

        $captains = $this->availability->eligibleNear(
            $attempt->center_lat, $attempt->center_lng, $attempt->current_radius_km, self::vehicleClassesFor($order->service_type), $attempt->id,
        );
        $users = User::query()->whereIn('id', $captains->pluck('user_id'))->get()->keyBy('id');

        foreach ($captains as $captain) {
            $added = OrderSearchRecipient::query()->insertOrIgnore([
                $this->recipientRow($attempt, $captain->user_id, $captain->distance_km, 'push'),
            ]);
            $user = $users->get($captain->user_id);
            if ($added === 0 || ! $user) {
                continue;
            }

            $notification = $this->notifications->notifyUser(
                $user,
                'طلب جديد قريب منك',
                $type->labelAr().' · على بُعد '.number_format($captain->distance_km, 1).' كم',
                'new_order',
                ['order_id' => $order->public_id, 'attempt_id' => $attempt->id],
            );
            OrderSearchRecipient::query()
                ->where('attempt_id', $attempt->id)
                ->where('captain_user_id', $captain->user_id)
                ->update(['notification_id' => $notification->id]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function recipientRow(OrderSearchAttempt $attempt, int $captainUserId, float $distanceKm, string $channel): array
    {
        return [
            'attempt_id' => $attempt->id,
            'order_id' => $attempt->order_id,
            'captain_user_id' => $captainUserId,
            'stage' => $attempt->stage,
            'distance_km' => round($distanceKm, 2),
            'channel' => $channel,
            'status' => 'sent',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Read before the transaction, for the same reason as CaptainSlots::holderOf().
     */
    private function orderIdOf(int $attemptId): int
    {
        return (int) OrderSearchAttempt::query()->findOrFail($attemptId, ['order_id'])->order_id;
    }

    /**
     * Locks the order before the attempt, like every other flow.
     *
     * @return array{0: Order, 1: OrderSearchAttempt}
     */
    private function lockAttempt(int $orderId, int $attemptId): array
    {
        return [
            Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail(),
            OrderSearchAttempt::query()->whereKey($attemptId)->lockForUpdate()->firstOrFail(),
        ];
    }

    private function finish(OrderSearchAttempt $attempt, string $status, string $reason): void
    {
        $attempt->update([
            'status' => $status,
            'end_reason' => $reason,
            'open_order_id' => null,
            'next_stage_at' => null,
            'ended_at' => now(),
        ]);
    }

    /**
     * Captains are searched around the pickup. Shop, gas and water orders only have a delivery point.
     *
     * @return array{0: ?float, 1: ?float}
     */
    private function center(Order $order): array
    {
        foreach (['pickup', 'delivery'] as $side) {
            $lat = $order->{"{$side}_lat"};
            $lng = $order->{"{$side}_lng"};
            if (Geo::isValid($lat, $lng)) {
                return [(float) $lat, (float) $lng];
            }
        }

        return [null, null];
    }

    /**
     * Orders that were waiting when this feature was deployed.
     */
    private function adoptOrdersWithoutAttempt(): void
    {
        $ids = Order::query()
            ->where('status', OrderStatus::WaitingOffers->value)
            ->whereNotIn('id', OrderSearchAttempt::query()->whereNotNull('open_order_id')->select('open_order_id'))
            ->limit(self::BATCH)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->guarded(fn () => DB::transaction(function () use ($id): void {
                $order = Order::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                $isOpen = OrderSearchAttempt::query()->where('open_order_id', $id)->exists();
                if ($order->status === OrderStatus::WaitingOffers->value && ! $isOpen) {
                    $attempt = $this->start($order);
                    // The original deadline still counts.
                    $attempt->update(['expires_at' => $order->created_at->addMinutes((int) $this->settings->all()['offer_window_minutes'])]);
                    Offer::query()->where('order_id', $id)->where('status', 'pending')->update(['search_attempt_id' => $attempt->id]);
                }
            }, 3), $id);
        }
    }

    private function guarded(callable $step, int $id): mixed
    {
        try {
            return $step();
        } catch (\Throwable $e) {
            // One broken order must not stop the others.
            Log::error('Order search step failed', ['id' => $id, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
