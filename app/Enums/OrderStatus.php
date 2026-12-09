<?php

namespace App\Enums;

enum OrderStatus: string
{
    case WaitingOffers = 'waitingOffers';
    case OfferSelected = 'offerSelected';
    case PickedUp = 'pickedUp';
    case OnTheWay = 'onTheWay';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function labelAr(): string
    {
        return match ($this) {
            self::WaitingOffers => 'بانتظار العروض',
            self::OfferSelected => 'تم اختيار مندوب',
            self::PickedUp => 'تم الاستلام',
            self::OnTheWay => 'في الطريق',
            self::Delivered => 'مكتمل',
            self::Cancelled => 'ملغى',
        };
    }

    public function chipClass(): string
    {
        return match ($this) {
            self::WaitingOffers => 'chip-waiting',
            self::OfferSelected => 'chip-selected',
            self::PickedUp, self::OnTheWay => 'chip-progress',
            self::Delivered => 'chip-done',
            self::Cancelled => 'chip-cancel',
        };
    }

    /** @return list<self> */
    public static function inProgress(): array
    {
        return [
            self::WaitingOffers,
            self::OfferSelected,
            self::PickedUp,
            self::OnTheWay,
        ];
    }

    public function isTerminal(): bool
    {
        return $this === self::Delivered || $this === self::Cancelled;
    }
}
