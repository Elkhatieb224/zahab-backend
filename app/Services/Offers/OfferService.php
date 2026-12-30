<?php

namespace App\Services\Offers;

use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\OrderStatus;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderSearchAttempt;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dispatch\CaptainSlots;
use App\Services\Dispatch\OrderDispatchService;
use App\Services\Notifications\NotificationService;
use App\Services\Orders\DeliveryCodeService;
use App\Services\Pricing\TaxService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OfferService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly DeliveryCodeService $deliveryCodes,
        private readonly OrderDispatchService $dispatch,
        private readonly CaptainSlots $slots,
        private readonly TaxService $tax,
    ) {}

    /**
     * The distance is measured here from the captain's saved position, never taken from the app.
     */
    public function submit(Order $order, Captain $captain, float $price, int $etaMinutes): Offer
    {
        if (! $captain->isApproved()) {
            throw new InvalidArgumentException('Captain not approved');
        }

        $this->dispatch->settle($order);

        return DB::transaction(function () use ($order, $captain, $price, $etaMinutes) {
            $captain = $this->slots->lock((int) $captain->user_id);
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            [$attempt, $distanceKm] = $this->dispatch->assertMayBid($locked, $captain);

            $pendingExists = Offer::query()
                ->where('order_id', $locked->id)
                ->where('captain_user_id', $captain->user_id)
                ->where('status', 'pending')
                ->exists();

            if ($pendingExists) {
                throw new InvalidArgumentException('لديك عرض مقدَّم على هذا الطلب');
            }

            $offer = Offer::query()->create([
                'order_id' => $locked->id,
                'search_attempt_id' => $attempt->id,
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

            $this->dispatch->markOffered($attempt, (int) $captain->user_id, $distanceKm);
            $locked->increment('offers_count');
            $this->recomputeLowest($locked);

            $customer = User::query()->find($locked->customer_user_id);
            if ($customer) {
                $quoted = app(\App\Services\Pricing\CustomerOfferQuote::class)->forBid($locked, $price);
                $this->notifications->notifyUser(
                    $customer,
                    'عرض جديد',
                    'وصلك عرض بقيمة '.number_format($quoted['total_sar'], 2).' ر.س شامل الضريبة والتكاليف',
                    'offers',
                    ['order_id' => $locked->public_id, 'offer_id' => $offer->id],
                );
            }

            return $offer->refresh();
        }, 3);
    }

    public function accept(Order $order, Offer $offer, ?int $adminId = null): Assignment
    {
        if ($offer->order_id !== $order->id) {
            throw new InvalidArgumentException('Offer does not belong to order');
        }

        return DB::transaction(function () use ($order, $offer, $adminId) {
            $captain = $this->slots->lock((int) $offer->captain_user_id);
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedOffer = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();

            if ($lockedOffer->order_id !== $locked->id) {
                throw new InvalidArgumentException('Offer does not belong to order');
            }

            if ($lockedOffer->status !== 'pending') {
                throw new InvalidArgumentException('Offer is not pending');
            }

            $this->stateMachine->assertTransition($locked->status, OrderStatus::OfferSelected);

            // The deadline counts even when the job that ends the search is late.
            $attempt = OrderSearchAttempt::query()->where('open_order_id', $locked->id)->lockForUpdate()->first();
            if (! $attempt || (int) $lockedOffer->search_attempt_id !== $attempt->id || $attempt->hasEnded()) {
                throw new InvalidArgumentException('انتهت مهلة هذا العرض');
            }
            if (! $captain->isApproved()) {
                throw new InvalidArgumentException('السائق لم يعد متاحًا، اختر عرضًا آخر');
            }

            $previousStatus = $locked->status;
            $lockedOffer->update(['status' => 'accepted']);

            $this->dispatch->closeOffers($locked, 'rejected', 'other_offer_accepted');
            $this->dispatch->stop($locked, OrderSearchAttempt::ACCEPTED, 'offer_accepted');

            $locked->fill([
                'status' => OrderStatus::OfferSelected->value,
                'price_sar' => $lockedOffer->price_sar,
                'delivery_fee_sar' => $lockedOffer->price_sar,
                'accepted_at' => now(),
                'status_changed_at' => now(),
            ])->save();
            $this->tax->sync($locked);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'from_status' => $previousStatus,
                'to_status' => OrderStatus::OfferSelected->value,
                'reason' => 'Offer #'.$lockedOffer->id.' accepted',
                'actor_type' => $adminId ? 'admin' : 'customer',
                'actor_id' => $adminId ?? $locked->customer_user_id,
                'created_at' => now(),
            ]);

            $assignment = $this->slots->assign($locked, $captain, $lockedOffer->id);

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
                    $assignment->status === 'queued' ? 'لديك طلب قادم' : 'تم قبول عرضك',
                    'قبل العميل عرضك وأصبح سعر التوصيل المعتمد '.number_format((float) $lockedOffer->price_sar, 2).' ر.س'
                        .($assignment->status === 'queued' ? '، ويبدأ تلقائيًا بعد إنهاء طلبك الحالي' : ''),
                    'offers',
                    ['order_id' => $locked->public_id],
                );
            }

            $customer = User::query()->find($locked->customer_user_id);
            if ($customer) {
                $this->notifications->notifyUser(
                    $customer,
                    'تم قبول العرض',
                    'سعر الرحلة المعتمد هو '.number_format(app(\App\Services\Pricing\CustomerOfferQuote::class)->forBid($locked, (float) $lockedOffer->price_sar)['total_sar'], 2).' ر.س شامل الضريبة والتكاليف',
                    'orders',
                    ['order_id' => $locked->public_id],
                );
            }

            return $assignment;
        }, 3);
    }

    public function withdraw(Offer $offer): Offer
    {
        return DB::transaction(function () use ($offer) {
            $locked = Offer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new InvalidArgumentException('Only pending offers can be withdrawn');
            }

            $locked->update(['status' => 'withdrawn', 'closed_reason' => 'captain_withdrew', 'closed_at' => now()]);
            $this->recomputeLowest(Order::query()->findOrFail($locked->order_id));

            return $locked->refresh();
        });
    }

    public function void(Offer $offer, int $adminId, ?string $reason = null): Offer
    {
        return DB::transaction(function () use ($offer, $adminId, $reason) {
            $offer->update(['status' => 'voided', 'closed_reason' => 'admin_voided', 'closed_at' => now()]);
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
