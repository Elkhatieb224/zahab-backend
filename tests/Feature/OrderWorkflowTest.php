<?php

namespace Tests\Feature;

use App\Domain\Orders\ServiceType;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PLACES = [
        'pickup_address' => 'الملقا', 'pickup_lat' => 24.71, 'pickup_lng' => 46.67,
        'delivery_address' => 'العليا', 'delivery_lat' => 24.75, 'delivery_lng' => 46.70,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_customer_can_create_order_and_accept_offer(): void
    {
        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966500000001',
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create([
            'user_id' => $customerUser->id,
            'full_name' => 'عميل تجريبي',
            'avatar_initials' => 'عت',
        ]);
        WalletAccount::query()->create([
            'customer_user_id' => $customerUser->id,
            'balance_sar' => 0,
        ]);

        $captainUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966500000002',
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Captain::query()->create([
            'user_id' => $captainUser->id,
            'full_name' => 'كابتن تجريبي',
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
            'presence' => 'online',
            'last_lat' => 24.72, 'last_lng' => 46.67, 'last_location_at' => now(),
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($customerUser);
        $create = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            'title' => 'توصيل ظرف',
            ...self::PLACES,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated();

        $orderPublicId = $create->json('data.id');

        Sanctum::actingAs($captainUser);
        $this->postJson('/api/v1/captain/presence', ['presence' => 'online'])->assertOk();

        $orderId = \App\Models\Order::query()->where('public_id', $orderPublicId)->value('id');

        $offer = $this->postJson("/api/v1/captain/orders/{$orderId}/offers", [
            'price_sar' => 25.50,
            'eta_minutes' => 20,
            'distance_km' => 3.2,
        ])->assertCreated()->assertJsonPath('data.distance_km', '1.11');

        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/orders/{$orderId}/offers/{$offer->json('data.id')}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'offerSelected');
    }

    public function test_car_rental_cannot_create_order(): void
    {
        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966500000099',
            'status' => 'active',
        ]);
        Customer::query()->create([
            'user_id' => $customerUser->id,
            'full_name' => 'عميل',
        ]);

        Sanctum::actingAs($customerUser);
        $this->postJson('/api/v1/customer/orders', [
            'service_type' => 'carRental',
            'payload' => [],
        ])->assertStatus(422);
    }
}
