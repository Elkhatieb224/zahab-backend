<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Order;
use App\Models\PricingRule;
use App\Services\Pricing\PricingService;
use App\Support\Geo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class SuggestedRoutePriceTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    private PricingService $pricing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        PricingRule::query()->update(['is_active' => false]);
        $this->pricing = app(PricingService::class);
        $this->rule(2, 10);
    }

    public function test_one_pickup_uses_the_route_to_delivery_and_the_admin_formula(): void
    {
        $customer = $this->customer();
        $captain = $this->captain(1);
        $order = $this->createOrder($customer);
        $km = round(Geo::distanceKm(24.7100000, 46.6700000, 24.75, 46.70), 2);
        $expected = number_format(($km * 2) + 10, 2, '.', '');

        $customerView = $this->as($customer)->getJson("/api/v1/customer/orders/{$order->public_id}")->assertOk()->json('data');
        $driverView = $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}")->assertOk()->json('data');

        $this->assertSame(number_format($km, 2, '.', ''), $customerView['trip_distance_km']);
        $this->assertSame($expected, $customerView['suggested_price_sar']);
        $this->assertSame($customerView['suggested_price_sar'], $driverView['suggested_price_sar']);
        $this->assertSame($customerView['trip_distance_km'], number_format((float) $driverView['trip_distance_km'], 2, '.', ''));
        $this->assertSame($expected, $order->fresh()->pricing_snapshot_json['suggested_price_sar']);
    }

    public function test_two_and_three_pickups_sum_each_leg_in_the_saved_order(): void
    {
        $two = $this->storeOrder([
            ['category' => 'supermarket', 'lat' => 24.7100000, 'lng' => 46.6700000],
            ['category' => 'pharmacy', 'lat' => 24.7200000, 'lng' => 46.6900000],
        ]);
        $three = $this->storeOrder([
            ['category' => 'supermarket', 'lat' => 24.7100000, 'lng' => 46.6700000],
            ['category' => 'pharmacy', 'lat' => 24.7200000, 'lng' => 46.6900000],
            ['category' => 'cafe', 'lat' => 24.7350000, 'lng' => 46.6800000],
        ]);

        $twoKm = $this->legs($two);
        $threeKm = $this->legs($three);
        $this->assertSame($twoKm, (float) $two->pricing_snapshot_json['trip_distance_km']);
        $this->assertSame($threeKm, (float) $three->pricing_snapshot_json['trip_distance_km']);
        $this->assertGreaterThan($twoKm, $threeKm);
        $this->assertSame(number_format(($twoKm * 2) + 10, 2, '.', ''), $two->pricing_snapshot_json['suggested_price_sar']);
        $this->assertSame(number_format(($threeKm * 2) + 10, 2, '.', ''), $three->pricing_snapshot_json['suggested_price_sar']);

        $direct = round(Geo::distanceKm(24.7100000, 46.6700000, 24.75, 46.70), 2);
        $this->assertGreaterThan($direct, $twoKm);
    }

    public function test_changing_pickup_order_changes_the_route_distance(): void
    {
        $first = $this->storeOrder([
            ['category' => 'supermarket', 'lat' => 24.7100000, 'lng' => 46.6700000],
            ['category' => 'pharmacy', 'lat' => 24.7800000, 'lng' => 46.6400000],
        ]);
        $second = $this->storeOrder([
            ['category' => 'pharmacy', 'lat' => 24.7800000, 'lng' => 46.6400000],
            ['category' => 'supermarket', 'lat' => 24.7100000, 'lng' => 46.6700000],
        ]);

        $this->assertNotSame(
            $first->pricing_snapshot_json['trip_distance_km'],
            $second->pricing_snapshot_json['trip_distance_km'],
        );
        $this->assertSame(['pharmacy', 'supermarket'], $second->payload['categories']);
        $this->assertSame('pharmacy', $second->payload['places'][0]['category']);
    }

    public function test_admin_rate_changes_apply_to_new_orders_only(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $customer = $this->customer();
        $captain = $this->captain(1);
        $order = $this->createOrder($customer);
        $before = $order->pricing_snapshot_json['suggested_price_sar'];

        $rule = PricingRule::query()->where('is_active', true)->firstOrFail();
        $this->pricing->updateRule($rule, [
            'price_per_km_sar' => 4,
            'min_delivery_fee_sar' => 12,
            'suggested_pricing_enabled' => true,
        ], $admin->id, 'تحديث السعر');

        $oldCustomer = $this->as($customer)->getJson("/api/v1/customer/orders/{$order->public_id}")->assertOk()->json('data');
        $oldDriver = $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}")->assertOk()->json('data');
        $this->assertSame($before, $oldCustomer['suggested_price_sar']);
        $this->assertSame($before, $oldDriver['suggested_price_sar']);

        $fresh = $this->createOrder($this->customer());
        $km = (float) $fresh->pricing_snapshot_json['trip_distance_km'];
        $this->assertSame(number_format(($km * 4) + 12, 2, '.', ''), $fresh->pricing_snapshot_json['suggested_price_sar']);
        $this->assertNotSame($before, $fresh->pricing_snapshot_json['suggested_price_sar']);
    }

    public function test_disabled_suggestion_and_missing_coordinates_return_no_price(): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $rule = PricingRule::query()->where('is_active', true)->firstOrFail();
        $this->pricing->updateRule($rule, [
            'price_per_km_sar' => 2,
            'min_delivery_fee_sar' => 10,
            'suggested_pricing_enabled' => false,
        ], $admin->id, 'إيقاف السعر المقترح');

        $order = $this->createOrder($this->customer());
        $this->assertNull($order->pricing_snapshot_json['suggested_price_sar']);

        $this->pricing->updateRule($rule->fresh(), [
            'price_per_km_sar' => 2,
            'min_delivery_fee_sar' => 10,
            'suggested_pricing_enabled' => true,
        ], $admin->id, 'إعادة التفعيل');

        $quote = $this->as($this->customer())->postJson('/api/v1/customer/orders/quote', [
            'service_type' => 'storeOrder',
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'payload' => [
                'categories' => ['supermarket', 'pharmacy'],
                'places' => [
                    ['category' => 'supermarket', 'lat' => 24.71, 'lng' => 46.67],
                    ['category' => 'pharmacy', 'address' => 'بلا إحداثيات'],
                ],
            ],
        ])->assertOk()->json('data');

        $this->assertNull($quote['suggested_price_sar']);
        $this->assertNull($quote['trip_distance_km']);
    }

    public function test_the_customer_app_cannot_set_the_suggested_price(): void
    {
        $customer = $this->customer();
        $created = $this->as($customer)->postJson('/api/v1/customer/orders', [
            'service_type' => 'deliverItem',
            'pickup_address' => 'الملقا',
            'pickup_lat' => 24.7100000,
            'pickup_lng' => 46.6700000,
            'delivery_address' => 'العليا',
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'suggested_price_sar' => 1,
            'price_sar' => 1,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated()->json('data');

        $km = round(Geo::distanceKm(24.7100000, 46.6700000, 24.75, 46.70), 2);
        $this->assertSame(number_format(($km * 2) + 10, 2, '.', ''), $created['suggested_price_sar']);
        $this->assertNotSame('1.00', $created['suggested_price_sar']);

        $quote = $this->as($customer)->postJson('/api/v1/customer/orders/quote', [
            'service_type' => 'deliverItem',
            'pickup_lat' => 24.7100000,
            'pickup_lng' => 46.6700000,
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'suggested_price_sar' => 1,
        ])->assertOk()->json('data');
        $this->assertSame($created['suggested_price_sar'], $quote['suggested_price_sar']);
    }

    private function rule(float $perKm, float $fixed): void
    {
        $admin = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
        $this->pricing->createRule([
            'name_ar' => 'تسعير المسار',
            'price_per_km_sar' => $perKm,
            'min_delivery_fee_sar' => $fixed,
            'service_fee_sar' => 0,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 10,
            'suggested_pricing_enabled' => true,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $admin->id, 'قاعدة الاختبار');
    }

    /** @param  list<array{category: string, lat: float, lng: float}>  $stops */
    private function storeOrder(array $stops): Order
    {
        $customer = $this->customer();
        $id = $this->as($customer)->postJson('/api/v1/customer/orders', [
            'service_type' => 'storeOrder',
            'delivery_address' => 'العليا',
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'payload' => [
                'categories' => array_column($stops, 'category'),
                'places' => array_map(fn (array $stop) => [
                    'category' => $stop['category'],
                    'address' => $stop['category'],
                    'lat' => $stop['lat'],
                    'lng' => $stop['lng'],
                ], $stops),
            ],
        ])->assertCreated()->json('data.id');

        return Order::query()->where('public_id', $id)->firstOrFail();
    }

    private function legs(Order $order): float
    {
        $points = $this->pricing->routePoints($order);
        $km = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $km += Geo::distanceKm($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1]);
        }

        return round($km, 2);
    }
}
