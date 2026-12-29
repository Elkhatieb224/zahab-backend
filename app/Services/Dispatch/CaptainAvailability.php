<?php

namespace App\Services\Dispatch;

use App\Enums\OrderStatus;
use App\Models\Assignment;
use App\Models\Captain;
use App\Support\Geo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only place that decides whether a captain may receive new orders.
 *
 * Presence is the captain's own choice. Being on a trip is read from the assignments,
 * and an out-of-date location hides the captain without changing the presence.
 */
class CaptainAvailability
{
    private const MESSAGES = [
        'not_approved' => 'حسابك غير معتمد لاستقبال الطلبات',
        'offline' => 'فعّل حالة التوفر لاستقبال الطلبات',
        'on_trip' => 'لا يمكنك تقديم عروض جديدة قبل الوصول لمرحلة «في الطريق»',
        'queue_full' => 'لديك طلب قادم بالفعل، أكمل طلبك الحالي أولًا',
        'location_stale' => 'موقعك غير محدّث، فعّل خدمة الموقع لاستقبال الطلبات القريبة',
    ];

    public function __construct(private readonly DispatchSettings $settings) {}

    /**
     * @return array{presence: string, on_trip: bool, availability: string, can_receive_orders: bool, message: ?string, location_at: ?string}
     */
    public function state(Captain $captain): array
    {
        $reason = $this->blockingReason($captain);
        $onTrip = $this->openAssignments($captain)->contains('status', 'active');

        return [
            'presence' => $captain->presence === 'online' ? 'online' : 'offline',
            'on_trip' => $onTrip,
            'availability' => $reason ?? ($onTrip ? 'accepting_next' : 'available'),
            'can_receive_orders' => $reason === null,
            'message' => $reason === null ? null : self::MESSAGES[$reason],
            'location_at' => $captain->last_location_at?->toIso8601String(),
        ];
    }

    public function blockingReason(Captain $captain): ?string
    {
        if (! $captain->isApproved() || $captain->user?->status !== 'active') {
            return 'not_approved';
        }
        if ($captain->presence !== 'online') {
            return 'offline';
        }

        $open = $this->openAssignments($captain);
        if ($open->contains('status', 'queued')) {
            return 'queue_full';
        }

        $active = $open->where('status', 'active');
        if ($active->contains(fn (Assignment $a) => $a->order?->status !== OrderStatus::OnTheWay->value)) {
            return 'on_trip';
        }

        return $this->hasFreshLocation($captain, $active->isNotEmpty()) ? null : 'location_stale';
    }

    public function message(string $reason): string
    {
        return self::MESSAGES[$reason];
    }

    /**
     * Eligible captains inside the radius, nearest first. The same rules as blockingReason(), as one query.
     *
     * @return Collection<int, object{user_id: int, distance_km: float}>
     */
    /**
     * @param  list<string>  $vehicleClasses
     */
    public function eligibleNear(float $lat, float $lng, float $radiusKm, array $vehicleClasses, ?int $exceptAttemptId = null): Collection
    {
        $box = Geo::boundingBox($lat, $lng, $radiusKm);
        $settings = $this->settings->all();

        $active = fn (Builder $q) => $q->from('assignments')
            ->whereColumn('assignments.captain_user_id', 'captains.user_id')
            ->where('assignments.status', 'active');

        return DB::table('captains')
            ->join('users', 'users.id', '=', 'captains.user_id')
            ->where('captains.kyc_status', 'approved')
            ->where('captains.presence', 'online')
            ->whereIn('captains.vehicle_class', $vehicleClasses)
            ->where('users.status', 'active')
            ->whereBetween('captains.last_lat', [$box['min_lat'], $box['max_lat']])
            ->whereBetween('captains.last_lng', [$box['min_lng'], $box['max_lng']])
            ->whereNotExists(fn (Builder $q) => $q->from('assignments')
                ->whereColumn('assignments.captain_user_id', 'captains.user_id')
                ->where('assignments.status', 'queued'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $free) => $free
                    ->whereNotExists($active)
                    ->where('captains.last_location_at', '>=', $this->freshSince($settings, false)))
                ->orWhere(fn (Builder $trip) => $trip
                    ->whereExists($active)
                    ->whereNotExists(fn (Builder $early) => $active($early)
                        ->join('orders', 'orders.id', '=', 'assignments.order_id')
                        ->where('orders.status', '!=', OrderStatus::OnTheWay->value))
                    ->where('captains.last_location_at', '>=', $this->freshSince($settings, true))))
            ->when($exceptAttemptId, fn (Builder $q) => $q->whereNotExists(fn (Builder $seen) => $seen
                ->from('order_search_recipients')
                ->whereColumn('order_search_recipients.captain_user_id', 'captains.user_id')
                ->where('order_search_recipients.attempt_id', $exceptAttemptId)))
            ->get(['captains.user_id', 'captains.last_lat', 'captains.last_lng'])
            ->map(fn (object $row) => (object) [
                'user_id' => (int) $row->user_id,
                'distance_km' => Geo::distanceKm($lat, $lng, (float) $row->last_lat, (float) $row->last_lng),
            ])
            ->filter(fn (object $row) => $row->distance_km <= $radiusKm)
            ->sortBy('distance_km')
            ->values();
    }

    private function hasFreshLocation(Captain $captain, bool $onTrip): bool
    {
        return Geo::isValid($captain->last_lat, $captain->last_lng)
            && $captain->last_location_at !== null
            && $captain->last_location_at->gte($this->freshSince($this->settings->all(), $onTrip));
    }

    /**
     * @param  array<string, int|bool>  $settings
     */
    private function freshSince(array $settings, bool $onTrip): Carbon
    {
        $key = $onTrip ? 'dispatch.location_ttl_trip_minutes' : 'dispatch.location_ttl_available_minutes';

        return now()->subMinutes((int) $settings[$key]);
    }

    /**
     * @return Collection<int, Assignment>
     */
    private function openAssignments(Captain $captain): Collection
    {
        return Assignment::query()
            ->with('order:id,status')
            ->where('captain_user_id', $captain->user_id)
            ->whereIn('status', ['active', 'queued'])
            ->get();
    }
}
