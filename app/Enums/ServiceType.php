<?php

namespace App\Enums;

enum ServiceType: string
{
    case StoreOrder = 'storeOrder';
    case DeliverItem = 'deliverItem';
    case GasWater = 'gasWater';
    case CarPeople = 'carPeople';
    case CarGoods = 'carGoods';
    case CarRental = 'carRental';

    public function labelAr(): string
    {
        return match ($this) {
            self::StoreOrder => 'اطلب من محل',
            self::DeliverItem => 'وصّل غرض',
            self::GasWater => 'الغاز والمياه',
            self::CarPeople => 'نقل أفراد',
            self::CarGoods => 'نقل أغراض',
            self::CarRental => 'تأجير سيارة',
        };
    }

    public function createsOrder(): bool
    {
        return $this !== self::CarRental;
    }

    public function vehicleClass(): string
    {
        return match ($this) {
            self::CarPeople, self::CarGoods, self::CarRental => 'car',
            default => 'bike',
        };
    }

    /** @return list<self> */
    public static function orderable(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $type) => $type->createsOrder()
        ));
    }
}
