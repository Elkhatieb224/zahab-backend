<?php

namespace Tests\Feature;

use App\Domain\Orders\ServiceType;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\EarningEntry;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FulfillmentFlowTest extends TestCase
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

    public function test_delivery_accrues_zero_commission_earning_and_stub_payment_works(): void
    {
        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966511111111',
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل']);
        WalletAccount::query()->create(['customer_user_id' => $customerUser->id, 'balance_sar' => 0]);

        $captainUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966522222222',
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Captain::query()->create([
            'user_id' => $captainUser->id,
            'full_name' => 'كابتن',
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
            'presence' => 'online',
            'last_lat' => 24.72, 'last_lng' => 46.67, 'last_location_at' => now(),
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($customerUser);
        $orderPublicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::StoreOrder->value,
            'title' => 'طلب محل',
            ...self::PLACES,
            'payload' => ['notes' => 'حليب'],
        ])->assertCreated()->json('data.id');

        $orderId = \App\Models\Order::query()->where('public_id', $orderPublicId)->value('id');

        Sanctum::actingAs($captainUser);
        $offerId = $this->postJson("/api/v1/captain/orders/{$orderId}/offers", [
            'price_sar' => 40,
            'eta_minutes' => 15,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/orders/{$orderId}/offers/{$offerId}/accept")->assertOk();

        Sanctum::actingAs($captainUser);
        $this->postJson("/api/v1/captain/orders/{$orderId}/invoice", [
            'lines' => [
                ['title' => 'حليب', 'amount_sar' => 12],
                ['title' => 'خبز', 'amount_sar' => 9],
            ],
        ])->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $customerUser->id,
            'category' => 'invoices',
            'title' => 'فاتورة جديدة',
        ]);

        Sanctum::actingAs($customerUser);
        $this->postJson("/api/v1/customer/orders/{$orderId}/invoice/decision", [
            'decision' => 'approve',
        ])->assertOk();

        $this->getJson("/api/v1/customer/orders/{$orderId}/invoice")
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.subtotal_sar', '21.00');

        $this->withHeader('Idempotency-Key', 'pay-1')
            ->postJson("/api/v1/customer/orders/{$orderId}/payments", [
                'method' => 'mada',
            ])->assertCreated()
            ->assertJsonPath('data.provider', 'stub')
            ->assertJsonPath('data.status', 'captured')
            ->assertJsonPath('data.stub', true)
            ->assertJsonPath('data.production_gateway', false);

        Sanctum::actingAs($captainUser);
        $this->postJson("/api/v1/captain/orders/{$orderId}/status", ['status' => 'pickedUp'])->assertOk();
        $this->postJson("/api/v1/captain/orders/{$orderId}/status", ['status' => 'onTheWay'])->assertOk();

        Sanctum::actingAs($customerUser);
        $deliveryCode = $this->getJson("/api/v1/customer/orders/{$orderPublicId}/delivery-code")
            ->assertOk()
            ->json('data.delivery_code');

        Sanctum::actingAs($captainUser);
        $this->postJson("/api/v1/captain/orders/{$orderId}/status", [
            'status' => 'delivered',
            'delivery_code' => $deliveryCode,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $earning = EarningEntry::query()->where('order_id', $orderId)->first();
        $this->assertNotNull($earning);
        $this->assertSame('0.00', number_format((float) $earning->commission_sar, 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $earning->gross_sar, 2, '.', ''));
        $this->assertSame('40.00', number_format((float) $earning->net_sar, 2, '.', ''));
        $this->assertSame('21.00', number_format((float) \App\Models\Invoice::query()->where('order_id', $orderId)->value('subtotal_sar'), 2, '.', ''));
    }
}
