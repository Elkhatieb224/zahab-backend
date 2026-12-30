<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Captain;
use App\Models\Order;
use App\Models\PricingRule;
use App\Models\ServiceArea;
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
        PricingRule::query()->update(['is_active' => false]);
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
        $expected = $pricing->estimateTripFare($order->pricing_snapshot_json, $tripKm);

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
        $farPrice = $pricing->estimateTripFare($farOrder->pricing_snapshot_json, $farKm ?? 0);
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

    public function test_store_order_price_follows_the_route_and_ignores_extra_place_fees(): void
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
            'special_order_fee_sar' => 0,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $admin->id);

        $customer = $this->customer();
        $captain = $this->captain(1);
        $places = [
            ['category' => 'supermarket', 'address' => 'السوبر', 'lat' => 24.7100000, 'lng' => 46.6700000],
            ['category' => 'pharmacy', 'address' => 'الصيدلية', 'lat' => 24.7100000, 'lng' => 46.7200000],
        ];
        $id = $this->as($customer)->postJson('/api/v1/customer/orders', [
            'service_type' => 'storeOrder',
            'delivery_address' => 'العليا',
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'payload' => [
                'categories' => ['supermarket', 'pharmacy'],
                'notes' => ['supermarket' => 'حليب', 'pharmacy' => 'دواء'],
                'places' => $places,
            ],
        ])->assertCreated()->json('data.id');

        $order = Order::query()->where('public_id', $id)->firstOrFail();
        $tripKm = $pricing->tripDistanceKm($order);
        $directKm = round(\App\Support\Geo::distanceKm(24.7100000, 46.6700000, 24.75, 46.70), 2);
        $expected = $pricing->estimateTripFare($order->pricing_snapshot_json, $tripKm ?? 0);

        $this->assertNotNull($tripKm);
        $legKm = round(
            \App\Support\Geo::distanceKm(24.7100000, 46.6700000, 24.7100000, 46.7200000)
            + \App\Support\Geo::distanceKm(24.7100000, 46.7200000, 24.75, 46.70),
            2,
        );
        $this->assertSame($legKm, $tripKm);
        $this->assertGreaterThan($directKm, $tripKm);
        $this->assertEqualsWithDelta(24.71, (float) $order->pickup_lat, 0.0001);

        $shown = $this->as($captain)->getJson("/api/v1/captain/orders/{$id}")->assertOk()->json('data');
        $this->assertSame(number_format($expected, 2, '.', ''), $shown['suggested_price_sar']);
        $this->assertEqualsWithDelta($tripKm, (float) $shown['trip_distance_km'], 0.01);
        $this->assertSame('السوبر', $shown['payload']['places'][0]['address']);
        $this->assertSame('5.00', $shown['extra_places_fee_sar']);
        $this->assertSame('5.00', number_format((float) $order->fresh()->extra_places_fee_sar, 2, '.', ''));
        $this->assertNotSame(number_format($expected + 5, 2, '.', ''), $shown['suggested_price_sar']);
    }

    public function test_an_area_rule_prices_an_order_that_arrived_without_a_service_area(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $area = ServiceArea::query()->create([
            'code' => 'bani-suef',
            'name_ar' => 'بني سويف',
            'center_lat' => 29.0661000,
            'center_lng' => 31.0994000,
            'is_active' => true,
        ]);
        $pricing = app(PricingService::class);
        $rule = $pricing->createRule([
            'name_ar' => 'تسعير بني سويف',
            'service_area_id' => $area->id,
            'price_per_km_sar' => 2.00,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 0,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 10.00,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $admin->id);

        $customer = $this->customer();
        $captain = $this->captain(1, [
            'last_lat' => 29.0700000,
            'last_lng' => 31.0900000,
        ]);
        $id = $this->as($customer)->postJson('/api/v1/customer/orders', [
            'service_type' => 'storeOrder',
            'delivery_address' => 'البيت – قسم بني سويف',
            'delivery_lat' => 29.0700000,
            'delivery_lng' => 31.0900000,
            'payload' => [
                'categories' => ['cafe'],
                'notes' => ['cafe' => 'قهوة'],
                'places' => [
                    ['category' => 'cafe', 'address' => 'قسم بني سويف', 'lat' => 29.0780000, 'lng' => 31.0980000],
                ],
            ],
        ])->assertCreated()->json('data.id');

        $order = Order::query()->where('public_id', $id)->firstOrFail();
        $tripKm = $pricing->tripDistanceKm($order);
        $expected = $pricing->estimateTripFare($pricing->snapshot($rule), $tripKm ?? 0);

        $this->assertSame($area->id, (int) $order->service_area_id);
        $this->assertNotNull($order->pricing_snapshot_json);
        $this->assertGreaterThan(1, $tripKm);

        $shown = $this->as($captain)->getJson("/api/v1/captain/orders/{$id}")->assertOk()->json('data');
        $this->assertSame(number_format($expected, 2, '.', ''), $shown['suggested_price_sar']);
        $this->assertEqualsWithDelta($tripKm, (float) $shown['trip_distance_km'], 0.01);

        $order->forceFill([
            'service_area_id' => null,
            'pricing_snapshot_json' => ['captured_at' => now()->toIso8601String()],
        ])->save();

        $again = $this->as($captain)->getJson("/api/v1/captain/orders/{$id}")->assertOk()->json('data');
        $this->assertSame($shown['suggested_price_sar'], $again['suggested_price_sar']);
        $this->assertEqualsWithDelta($tripKm, (float) $again['trip_distance_km'], 0.01);
    }

    public function test_operating_fees_follow_the_rule_when_the_snapshot_is_incomplete(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        app(PricingService::class)->createRule([
            'name_ar' => 'تسعير التوصيل',
            'price_per_km_sar' => 2.00,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 2.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 10.00,
            'peak_hour_fee_sar' => 0,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $admin->id);

        $customer = $this->customer();
        $order = $this->createOrder($customer);
        $order->forceFill(['pricing_snapshot_json' => ['captured_at' => now()->toIso8601String()]])->save();

        $shown = $this->as($customer)->getJson("/api/v1/customer/orders/{$order->public_id}")->assertOk()->json('data');
        $this->assertSame('2.00', $shown['operational_fee_sar']);
    }
}
