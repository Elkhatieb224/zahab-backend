<?php

namespace Tests\Feature;

use App\Models\Captain;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerOfferPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_the_offer_with_tax_and_operating_costs(): void
    {
        $this->seed();

        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);

        $captainUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Captain::query()->create([
            'user_id' => $captainUser->id,
            'full_name' => 'ماجد السبيعي',
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
            'presence' => 'online',
            'last_lat' => 24.72,
            'last_lng' => 46.67,
            'last_location_at' => now(),
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => 'storeOrder',
            'title' => 'اطلب من محل',
            'delivery_address' => 'العليا',
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'payload' => [
                'categories' => ['supermarket', 'pharmacy'],
                'notes' => ['supermarket' => 'حليب', 'pharmacy' => 'دواء'],
                'places' => [
                    ['category' => 'supermarket', 'address' => 'بنده', 'lat' => 24.71, 'lng' => 46.67],
                    ['category' => 'pharmacy', 'address' => 'النهدي', 'lat' => 24.71, 'lng' => 46.72],
                ],
            ],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($captainUser);
        $this->postJson("/api/v1/captain/orders/{$orderId}/offers", [
            'price_sar' => 1,
            'eta_minutes' => 6,
        ])->assertCreated()
            ->assertJsonPath('data.price_sar', '1.00');

        Sanctum::actingAs($customer);
        $offer = $this->getJson("/api/v1/customer/orders/{$orderId}/offers")
            ->assertOk()
            ->json('data.0');

        $this->assertSame('1.00', $offer['delivery_fee_sar']);
        $this->assertSame('5.00', $offer['extra_places_fee_sar']);
        $this->assertSame('0.90', $offer['tax_sar']);
        $this->assertSame('6.90', $offer['price_sar']);
        $this->assertSame('6.90', $offer['customer_price_sar']);
        $this->assertTrue($offer['price_includes_costs']);
    }
}
