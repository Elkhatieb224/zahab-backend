<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\PricingRule;
use App\Services\Pricing\PricingService;
use Illuminate\Database\Seeder;

class PricingSeeder extends Seeder
{
    public function run(): void
    {
        if (PricingRule::query()->where('is_active', true)->exists()) {
            return;
        }

        $adminId = AdminUser::query()->orderBy('id')->value('id');
        if ($adminId === null) {
            return;
        }

        app(PricingService::class)->createRule([
            'name_ar' => 'تسعير التوصيل',
            'name_en' => 'Delivery pricing',
            'price_per_km_sar' => 2.50,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 0,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 0,
            'special_order_fee_sar' => 0,
            'peak_hour_fee_sar' => 0,
            'effective_from' => now(),
            'is_active' => true,
        ], (int) $adminId, 'قاعدة التسعير الأساسية');
    }
}
