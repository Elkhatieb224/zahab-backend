<?php

namespace App\Services\Orders;

use App\Domain\Orders\OrderStatus;
use App\Models\Order;
use App\Services\Audit\AuditLogger;
use App\Services\Dispatch\CaptainSlots;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class DeliveryCodeService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly AuditLogger $audit,
        private readonly CaptainSlots $slots,
    ) {}

    public function issue(Order $order): void
    {
        if ($order->delivery_code_hash && $order->delivery_code_used_at === null) {
            return;
        }

        $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $ttl = max(30, (int) config('zahab.delivery_code_ttl_minutes', 1440));

        $order->forceFill([
            'delivery_code_hash' => Hash::make($code),
            'delivery_code_cipher' => Crypt::encryptString($code),
            'delivery_code_expires_at' => now()->addMinutes($ttl),
            'delivery_code_attempts' => 0,
            'delivery_code_used_at' => null,
            'delivery_code_verified_at' => null,
            'delivery_verification_result' => 'issued',
        ])->save();
    }

    /**
     * @return array{delivery_code: string, expires_at: ?string}
     */
    public function revealForCustomer(Order $order, int $customerUserId): array
    {
        if ((int) $order->customer_user_id !== $customerUserId) {
            throw new InvalidArgumentException('Not your order');
        }

        return DB::transaction(function () use ($order) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [
                OrderStatus::OfferSelected->value,
                OrderStatus::PickedUp->value,
                OrderStatus::OnTheWay->value,
            ], true)) {
                throw new InvalidArgumentException('Delivery code is not available for this order');
            }

            if ($locked->delivery_code_used_at !== null) {
                throw new InvalidArgumentException('Delivery code already used');
            }

            if (! $locked->delivery_code_hash || ! $locked->delivery_code_cipher) {
                $this->issue($locked);
                $locked->refresh();
            }

            if ($locked->delivery_code_expires_at && $locked->delivery_code_expires_at->isPast()) {
                throw new InvalidArgumentException('Delivery code expired');
            }

            return [
                'delivery_code' => Crypt::decryptString($locked->delivery_code_cipher),
                'expires_at' => optional($locked->delivery_code_expires_at)?->toIso8601String(),
            ];
        });
    }

    public function canSkip(Order $order): bool
    {
        if ($order->payment_status !== 'captured' || $order->status !== OrderStatus::OnTheWay->value) {
            return false;
        }

        $changedAt = $order->status_changed_at;
        if ($changedAt === null) {
            return false;
        }

        $wait = max(1, (int) config('zahab.delivery_code_skip_after_minutes', 5));

        return $changedAt->lte(now()->subMinutes($wait));
    }

    public function confirmWithoutCode(Order $order, int $captainUserId): Order
    {
        $result = DB::transaction(function () use ($order, $captainUserId) {
            $locked = $this->slots->lockOrder($order->id, $captainUserId);

            if (! $locked->isHeldBy($captainUserId)) {
                $this->recordResult($locked, 'forbidden');

                return 'Not your assignment';
            }

            if ($locked->status === OrderStatus::Delivered->value || $locked->delivery_code_used_at !== null) {
                $this->recordResult($locked, 'already_used');

                return 'Delivery code already used';
            }

            if ($locked->status !== OrderStatus::OnTheWay->value) {
                $this->recordResult($locked, 'invalid_status');

                return 'Order is not ready for delivery';
            }

            if (! $this->canSkip($locked)) {
                $this->recordResult($locked, 'code_required');

                return 'Delivery code is required';
            }

            $locked->forceFill([
                'delivery_code_used_at' => now(),
                'delivery_code_verified_at' => now(),
                'delivery_verification_result' => 'skipped_paid',
                'delivery_code_cipher' => null,
            ])->save();

            $delivered = $this->orders->transition($locked->fresh(), OrderStatus::Delivered, actorUserId: $captainUserId);

            $this->audit->log(
                action: 'order.delivery_verify',
                entityType: 'order',
                entityId: (string) $delivered->id,
                after: ['result' => 'skipped_paid', 'status' => $delivered->status],
            );

            return $delivered;
        }, 3);

        if (is_string($result)) {
            throw new InvalidArgumentException($result);
        }

        return $result;
    }

    public function confirm(Order $order, int $captainUserId, string $code): Order
    {
        $normalized = preg_replace('/\D+/', '', $code) ?? '';

        // A refusal is returned, not thrown, so the failed attempt is saved and counted.
        $result = DB::transaction(function () use ($order, $captainUserId, $normalized) {
            $locked = $this->slots->lockOrder($order->id, $captainUserId);

            if (! $locked->isHeldBy($captainUserId)) {
                $this->recordResult($locked, 'forbidden');
                return 'Not your assignment';
            }

            if ($locked->status === OrderStatus::Delivered->value || $locked->delivery_code_used_at !== null) {
                $this->recordResult($locked, 'already_used');
                return 'Delivery code already used';
            }

            if ($locked->status !== OrderStatus::OnTheWay->value) {
                $this->recordResult($locked, 'invalid_status');
                return 'Order is not ready for delivery';
            }

            if (! $locked->delivery_code_hash) {
                $this->recordResult($locked, 'missing');
                return 'Delivery code is missing';
            }

            if ($locked->delivery_code_expires_at && $locked->delivery_code_expires_at->isPast()) {
                $this->recordResult($locked, 'expired');
                return 'Delivery code expired';
            }

            $maxAttempts = max(1, (int) config('zahab.delivery_code_max_attempts', 5));
            if ((int) $locked->delivery_code_attempts >= $maxAttempts) {
                $this->recordResult($locked, 'locked');
                return 'Delivery code attempts exceeded';
            }

            if (strlen($normalized) !== 4 || ! Hash::check($normalized, $locked->delivery_code_hash)) {
                $locked->delivery_code_attempts = (int) $locked->delivery_code_attempts + 1;
                $locked->delivery_verification_result = 'rejected';
                $locked->save();
                $this->audit->log(
                    action: 'order.delivery_verify',
                    entityType: 'order',
                    entityId: (string) $locked->id,
                    after: ['result' => 'rejected'],
                );
                return 'Invalid delivery code';
            }

            $locked->forceFill([
                'delivery_code_used_at' => now(),
                'delivery_code_verified_at' => now(),
                'delivery_verification_result' => 'verified',
                'delivery_code_cipher' => null,
            ])->save();

            $delivered = $this->orders->transition($locked->fresh(), OrderStatus::Delivered, actorUserId: $captainUserId);

            $this->audit->log(
                action: 'order.delivery_verify',
                entityType: 'order',
                entityId: (string) $delivered->id,
                after: ['result' => 'verified', 'status' => $delivered->status],
            );

            return $delivered;
        }, 3);

        if (is_string($result)) {
            throw new InvalidArgumentException($result);
        }

        return $result;
    }

    private function recordResult(Order $order, string $result): void
    {
        $order->forceFill(['delivery_verification_result' => $result])->save();
        $this->audit->log(
            action: 'order.delivery_verify',
            entityType: 'order',
            entityId: (string) $order->id,
            after: ['result' => $result],
        );
    }
}
