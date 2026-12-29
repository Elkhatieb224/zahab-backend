<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Captain;
use App\Models\Order;
use App\Services\Pricing\PricingService;
use App\Support\Geo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class CaptainSuggestedPriceTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Captain::query()->update(['presence' => 'offline']);
    }

    public function test_an_open_order_suggests_the_frozen_policy_price_for_the_trip(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $pricing = app(PricingService::class);
        $rule = $pricing->createRule([
            'name_ar' => 'تسعير التوصيل',
            'price_per_km_sar' => 2.00,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 2.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 10.00,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $admin->id, 'قاعدة الاختبار');

        $captain = $this->captain(1);
        $order = $this->createOrder($this->customer());
        $tripKm = round(Geo::distanceKm(24.7100000, 46.6700000, 24.75, 46.70), 2);
        $expected = $pricing->estimateDeliveryFee($rule, $tripKm);

        $shown = $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}")->assertOk()->json('data');

        $this->assertEqualsWithDelta($tripKm, (float) $shown['trip_distance_km'], 0.01);
        $this->assertSame(number_format($expected, 2, '.', ''), $shown['suggested_price_sar']);
        $this->assertSame('percent', $shown['commission_type']);
        $this->assertSame('10.00', $shown['commission_value']);
        $this->assertNotSame('85.00', $shown['suggested_price_sar']);

        $demand = $this->as($captain)->getJson('/api/v1/captain/orders/demand')->assertOk()->json('data.0');
        $this->assertSame($shown['suggested_price_sar'], $demand['suggested_price_sar']);

        $pricing->updateRule($rule, [
            'price_per_km_sar' => 9.00,
            'min_delivery_fee_sar' => 40.00,
            'service_fee_sar' => 8.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 25.00,
        ], $admin->id, 'تغيير لاحق');

        $again = $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}")->assertOk()->json('data');
        $this->assertSame($shown['suggested_price_sar'], $again['suggested_price_sar']);
        $this->assertSame('10.00', $again['commission_value']);

        $far = $this->as($this->customer())->postJson('/api/v1/customer/orders', [
            'service_type' => 'carPeople',
            'pickup_address' => 'الملقا',
            'pickup_lat' => 24.7100000,
            'pickup_lng' => 46.6700000,
            'delivery_address' => 'المطار',
            'delivery_lat' => 24.9600000,
            'delivery_lng' => 46.7000000,
            'payload' => ['description' => 'راكب'],
        ])->assertCreated()->json('data.id');
        $farOrder = Order::query()->where('public_id', $far)->firstOrFail();
        $farKm = $pricing->tripDistanceKm($farOrder);
        $farPrice = $pricing->estimateDeliveryFee($rule->fresh(), $farKm ?? 0);
        $this->assertGreaterThan($tripKm, $farKm);

        $car = $this->captain(1, ['vehicle_class' => 'car']);
        $farShown = $this->as($car)->getJson("/api/v1/captain/orders/{$far}")->assertOk()->json('data');
        $this->assertSame(number_format($farPrice, 2, '.', ''), $farShown['suggested_price_sar']);
        $this->assertNotSame($shown['suggested_price_sar'], $farShown['suggested_price_sar']);
    }

    public function test_a_company_captain_sees_no_delivery_commission_on_the_suggestion(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        app(PricingService::class)->createRule([
            'name_ar' => 'تسعير التوصيل',
            'price_per_km_sar' => 2.00,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 2.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 10.00,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $admin->id);

        $captain = $this->captain(1, ['driver_type' => Captain::TYPE_COMPANY]);
        $order = $this->createOrder($this->customer());

        $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}")
            ->assertOk()
            ->assertJsonPath('data.commission_value', '0.00');
    }
}
