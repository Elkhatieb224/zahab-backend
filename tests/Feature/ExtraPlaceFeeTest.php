<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Pricing\TaxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExtraPlaceFeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_a_second_store_place_adds_five_riyals_to_the_invoice_total(): void
    {
        [$customer] = $this->customerWithWallet(200);

        Sanctum::actingAs($customer);
        $id = $this->postJson('/api/v1/customer/orders', [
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

        $order = Order::query()->where('public_id', $id)->firstOrFail();
        $this->assertSame('5.00', number_format((float) $order->extra_places_fee_sar, 2, '.', ''));

        $this->getJson("/api/v1/customer/orders/{$id}")
            ->assertOk()
            ->assertJsonPath('data.extra_places_fee_sar', '5.00');

        $order->update([
            'status' => 'onTheWay',
            'price_sar' => 50,
            'delivery_fee_sar' => 50,
            'purchases_amount_sar' => 100,
            'tax_sar' => 0,
            'discount_sar' => 0,
            'payment_status' => 'unpaid',
        ]);
        app(TaxService::class)->sync($order->fresh());

        $this->postJson("/api/v1/customer/orders/{$id}/payments", [
            'method' => 'wallet',
        ])->assertCreated();

        $this->assertSame('163.25', number_format((float) $order->fresh()->total_paid_sar, 2, '.', ''));
        $this->assertSame('8.25', number_format((float) $order->fresh()->tax_sar, 2, '.', ''));
    }

    public function test_a_single_store_place_has_no_extra_fee(): void
    {
        [$customer] = $this->customerWithWallet(0);

        Sanctum::actingAs($customer);
        $id = $this->postJson('/api/v1/customer/orders', [
            'service_type' => 'storeOrder',
            'title' => 'اطلب من محل',
            'pickup_address' => 'بنده',
            'pickup_lat' => 24.71,
            'pickup_lng' => 46.67,
            'delivery_address' => 'العليا',
            'delivery_lat' => 24.75,
            'delivery_lng' => 46.70,
            'payload' => [
                'categories' => ['supermarket'],
                'notes' => ['supermarket' => 'حليب'],
            ],
        ])->assertCreated()->json('data.id');

        $this->getJson("/api/v1/customer/orders/{$id}")
            ->assertOk()
            ->assertJsonPath('data.extra_places_fee_sar', '0.00');
    }

    /** @return array{0: User} */
    private function customerWithWallet(float $balance): array
    {
        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);
        WalletAccount::query()->create([
            'customer_user_id' => $customer->id,
            'balance_sar' => $balance,
        ]);

        return [$customer];
    }
}
