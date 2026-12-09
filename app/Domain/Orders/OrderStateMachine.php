<?php

namespace App\Domain\Orders;

use DomainException;

/**
 * Enforces Confirmed order status transitions (docs 04 / 07).
 */
final class OrderStateMachine
{
    /**
     * @var array<string, list<string>>
     */
    private const ALLOWED = [
        'waitingOffers' => ['offerSelected', 'cancelled'],
        'offerSelected' => ['pickedUp', 'cancelled'],
        'pickedUp' => ['onTheWay', 'cancelled'],
        'onTheWay' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    public function canTransition(OrderStatus|string $from, OrderStatus|string $to): bool
    {
        $fromValue = $from instanceof OrderStatus ? $from->value : $from;
        $toValue = $to instanceof OrderStatus ? $to->value : $to;

        return in_array($toValue, self::ALLOWED[$fromValue] ?? [], true);
    }

    public function assertTransition(OrderStatus|string $from, OrderStatus|string $to): void
    {
        if (! $this->canTransition($from, $to)) {
            $fromValue = $from instanceof OrderStatus ? $from->value : $from;
            $toValue = $to instanceof OrderStatus ? $to->value : $to;

            throw new DomainException("Invalid order transition {$fromValue} → {$toValue}");
        }
    }

    public function customerMayCancel(OrderStatus|string $status): bool
    {
        $value = $status instanceof OrderStatus ? $status->value : $status;

        return in_array($value, ['waitingOffers', 'offerSelected'], true);
    }

    /**
     * Admin force_status may jump with audit; still blocks terminal→anything.
     */
    public function adminMayForce(OrderStatus|string $from, OrderStatus|string $to): bool
    {
        $fromStatus = $from instanceof OrderStatus ? $from : OrderStatus::from($from);
        $toStatus = $to instanceof OrderStatus ? $to : OrderStatus::from($to);

        if ($fromStatus->isTerminal()) {
            return false;
        }

        return $fromStatus !== $toStatus;
    }
}
