<?php

namespace App\Services\Dispatch;

use App\Enums\OrderStatus;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use InvalidArgumentException;

/**
 * One active and one queued order per captain.
 *
 * Every method runs inside the caller's transaction. Lock order everywhere is
 * captain, then order, then attempt/offer/assignment, so two flows cannot deadlock.
 */
class CaptainSlots
{
    public function __construct(
        private readonly CaptainLocations $locations,
        private readonly NotificationService $notifications,
    ) {}

    public function lock(int $captainUserId): Captain
    {
        return Captain::query()->whereKey($captainUserId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Read this before the transaction: a plain read inside it would fix an old snapshot in MySQL.
     */
    public function holderOf(int $orderId): ?int
    {
        $captainId = Assignment::query()
            ->where('order_id', $orderId)
            ->whereIn('status', ['active', 'queued'])
            ->value('captain_user_id');

        return $captainId ? (int) $captainId : null;
    }

    /**
     * Locks the captains first, then the order.
     */
    public function lockOrder(int $orderId, ?int ...$captainIds): Order
    {
        $captainIds = array_unique(array_filter($captainIds));
        sort($captainIds);
        array_map($this->lock(...), $captainIds);

        $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

        // The order may have been accepted after holderOf(). A deadlock here is retried by the transaction.
        $holderId = Assignment::query()
            ->where('order_id', $orderId)
            ->whereIn('status', ['active', 'queued'])
            ->lockForUpdate()
            ->value('captain_user_id');
        if ($holderId && ! in_array((int) $holderId, $captainIds, true)) {
            $this->lock((int) $holderId);
        }

        return $order;
    }

    /**
     * Gives the order to the captain: at once when free, or as the next order when on the way.
     */
    public function assign(Order $order, Captain $lockedCaptain, int $offerId): Assignment
    {
        $captainId = (int) $lockedCaptain->user_id;
        $open = Assignment::query()
            ->with('order:id,status')
            ->where('captain_user_id', $captainId)
            ->whereIn('status', ['active', 'queued'])
            ->where('order_id', '!=', $order->id)
            ->lockForUpdate()
            ->get();

        if ($open->contains('status', 'queued')) {
            throw new InvalidArgumentException('السائق لديه طلب قادم بالفعل، اختر عرضًا آخر');
        }

        $active = $open->where('status', 'active');
        if ($active->contains(fn (Assignment $a) => $a->order?->status !== OrderStatus::OnTheWay->value)) {
            throw new InvalidArgumentException('السائق مشغول بطلب آخر حاليًا، اختر عرضًا آخر');
        }

        $status = $active->isEmpty() ? 'active' : 'queued';

        // A released row can exist when the order was sent again; its history is in order_status_histories.
        $assignment = Assignment::query()->updateOrCreate(['order_id' => $order->id], [
            'offer_id' => $offerId,
            'captain_user_id' => $captainId,
            'status' => $status,
            'slot_key' => "{$status}:{$captainId}",
            'assigned_at' => now(),
            'activated_at' => $status === 'active' ? now() : null,
            'completed_at' => null,
        ]);

        // The captain cannot serve other customers now, so their open offers would only mislead.
        Offer::query()
            ->where('captain_user_id', $captainId)
            ->where('status', 'pending')
            ->where('order_id', '!=', $order->id)
            ->get()
            ->each(fn (Offer $offer) => $offer->update([
                'status' => 'withdrawn', 'closed_reason' => 'captain_busy', 'closed_at' => now(),
            ]));

        if ($status === 'active') {
            $this->locations->startTrip($order, $lockedCaptain);
        }

        return $assignment;
    }

    /**
     * Ends the captain's hold on the order, then starts the queued order when the active one ended.
     *
     * @param  string  $status  completed or cancelled
     */
    public function release(Order $order, string $status): void
    {
        $assignment = Assignment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', ['active', 'queued'])
            ->lockForUpdate()
            ->first();
        if (! $assignment) {
            return;
        }

        $wasActive = $assignment->status === 'active';
        $assignment->update([
            'status' => $status,
            'slot_key' => null,
            'completed_at' => $status === 'completed' ? now() : null,
        ]);

        if ($wasActive) {
            $this->locations->endTrip($order, (int) $assignment->captain_user_id, 'end');
            $this->startQueued((int) $assignment->captain_user_id);
        }
    }

    /**
     * Moves an open order to another captain, who must have a free slot.
     */
    public function transfer(Order $order, Captain $lockedCaptain, int $offerId): Assignment
    {
        $current = Assignment::query()
            ->where('order_id', $order->id)
            ->whereIn('status', ['active', 'queued'])
            ->lockForUpdate()
            ->first();

        if ($current && (int) $current->captain_user_id === (int) $lockedCaptain->user_id) {
            return $current;
        }

        $previousId = $current ? (int) $current->captain_user_id : null;
        $wasActive = $current?->status === 'active';
        if ($wasActive) {
            $this->locations->endTrip($order, $previousId, 'handover');
        }

        $assignment = $this->assign($order, $lockedCaptain, $offerId);
        if ($assignment->status === 'queued' && $order->status !== OrderStatus::OfferSelected->value) {
            throw new InvalidArgumentException('السائق المختار لديه طلب حالي، ولا يمكنه استلام طلب بدأ تنفيذه');
        }
        if ($wasActive) {
            $this->startQueued($previousId);
        }

        return $assignment;
    }

    private function startQueued(int $captainId): void
    {
        $stillBusy = Assignment::query()->where('captain_user_id', $captainId)->where('status', 'active')->exists();
        $next = $stillBusy ? null : Assignment::query()
            ->where('captain_user_id', $captainId)
            ->where('status', 'queued')
            ->lockForUpdate()
            ->first();
        $order = $next?->order;
        if (! $order) {
            return;
        }

        $next->update(['status' => 'active', 'slot_key' => "active:{$captainId}", 'activated_at' => now()]);
        $this->locations->startTrip($order, Captain::query()->findOrFail($captainId));

        $data = ['order_id' => $order->public_id, 'status' => $order->status];
        if ($captainUser = User::query()->find($captainId)) {
            $this->notifications->notifyUser($captainUser, 'بدأ طلبك القادم', 'طلبك القادم أصبح الطلب الحالي، توجّه لموقع الاستلام.', 'orders', $data);
        }
        if ($customer = User::query()->find($order->customer_user_id)) {
            $this->notifications->notifyUser($customer, 'بدأ تنفيذ طلبك', 'أنهى السائق طلبه السابق وبدأ تنفيذ طلبك.', 'orders', $data);
        }
    }
}
