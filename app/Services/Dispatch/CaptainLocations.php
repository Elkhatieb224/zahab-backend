<?php

namespace App\Services\Dispatch;

use App\Enums\OrderStatus;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Order;
use App\Models\OrderLocation;
use App\Models\OrderTripPoint;
use App\Support\Geo;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Keeps one current position per captain and per active order, plus the start and end points.
 *
 * Positions stay in MySQL. Nothing here is sent to Firebase.
 */
class CaptainLocations
{
    /**
     * Position of an online captain, used to find orders nearby.
     */
    public function update(int $captainUserId, float $lat, float $lng, ?DateTimeInterface $recordedAt = null): void
    {
        $this->store($captainUserId, $lat, $lng, $this->checkedTime($lat, $lng, $recordedAt));
    }

    /**
     * Position during a trip. Updates the order's single current row.
     */
    public function updateForOrder(
        Order $order,
        int $captainUserId,
        float $lat,
        float $lng,
        ?float $heading = null,
        ?float $speedKmh = null,
        ?DateTimeInterface $recordedAt = null,
    ): OrderLocation {
        $at = $this->checkedTime($lat, $lng, $recordedAt);

        return DB::transaction(function () use ($order, $captainUserId, $lat, $lng, $heading, $speedKmh, $at) {
            // The captain lock also stops a reassignment from slipping in between the check and the write.
            $captain = Captain::query()->whereKey($captainUserId)->lockForUpdate()->firstOrFail();
            $status = Assignment::query()
                ->where('order_id', $order->id)
                ->where('captain_user_id', $captainUserId)
                ->whereIn('status', ['active', 'queued'])
                ->value('status');

            if ($status === null) {
                throw new InvalidArgumentException('Not your assignment');
            }
            if ($status !== 'active' || OrderStatus::tryFrom((string) $order->fresh()?->status)?->isTerminal()) {
                throw new InvalidArgumentException('Location updates are not allowed for this order status');
            }
            if ($captain->last_location_at && $at->lt($captain->last_location_at)) {
                throw new InvalidArgumentException('Stale location update');
            }

            $this->store($captainUserId, $lat, $lng, $at);
            $this->archivePoint($order->id, $captainUserId, 'start', $lat, $lng, $at);

            return OrderLocation::query()->updateOrCreate(['order_id' => $order->id, 'is_current' => true], [
                'captain_user_id' => $captainUserId,
                'lat' => $lat,
                'lng' => $lng,
                'heading' => $heading,
                'speed_kmh' => $speedKmh,
                'recorded_at' => $at,
                'created_at' => now(),
            ]);
        }, 3);
    }

    public function startTrip(Order $order, Captain $captain): void
    {
        if (Geo::isValid($captain->last_lat, $captain->last_lng) && $captain->last_location_at) {
            $this->archivePoint($order->id, (int) $captain->user_id, 'start', (float) $captain->last_lat, (float) $captain->last_lng, $captain->last_location_at);
        }
    }

    /**
     * Archives the last position and detaches it from the order, so nobody reads it as current.
     */
    public function endTrip(Order $order, int $captainUserId, string $kind): void
    {
        $current = OrderLocation::query()
            ->where('order_id', $order->id)
            ->where('is_current', true)
            ->lockForUpdate()
            ->first();
        if (! $current) {
            return;
        }

        if ((int) $current->captain_user_id === $captainUserId) {
            $this->archivePoint($order->id, $captainUserId, $kind, (float) $current->lat, (float) $current->lng, $current->recorded_at);
        }
        $current->update(['is_current' => null]);
    }

    private function store(int $captainUserId, float $lat, float $lng, DateTimeInterface $at): void
    {
        Captain::query()
            ->whereKey($captainUserId)
            ->where(fn ($q) => $q->whereNull('last_location_at')->orWhere('last_location_at', '<=', $at))
            ->update(['last_lat' => $lat, 'last_lng' => $lng, 'last_location_at' => $at]);
    }

    /**
     * The first start point of a captain on an order is kept; an end point is written once per trip.
     */
    private function archivePoint(int $orderId, int $captainUserId, string $kind, float $lat, float $lng, DateTimeInterface $at): void
    {
        $latest = OrderTripPoint::query()
            ->where('order_id', $orderId)
            ->where('captain_user_id', $captainUserId)
            ->latest('id')
            ->value('kind');
        if ($kind === 'start' && $latest === 'start') {
            return;
        }

        OrderTripPoint::query()->create([
            'order_id' => $orderId,
            'captain_user_id' => $captainUserId,
            'kind' => $kind,
            'lat' => $lat,
            'lng' => $lng,
            'recorded_at' => $at,
            'created_at' => now(),
        ]);
    }

    private function checkedTime(float $lat, float $lng, ?DateTimeInterface $recordedAt): CarbonImmutable
    {
        if (! Geo::isValid($lat, $lng)) {
            throw new InvalidArgumentException('Invalid coordinates');
        }

        // Stored in the application timezone, whatever offset the phone sent.
        $at = $recordedAt
            ? CarbonImmutable::instance($recordedAt)->setTimezone(config('app.timezone'))
            : CarbonImmutable::now();
        if ($at->gt(now()->addSeconds(30))) {
            throw new InvalidArgumentException('Location timestamp is in the future');
        }
        if ($at->lt(now()->subSeconds((int) config('zahab.location_max_age_seconds', 120)))) {
            throw new InvalidArgumentException('Location update is too old');
        }

        return $at;
    }
}
