<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderTaxTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpaid_order_details_include_vat_on_the_delivery_fee(): void
    {
        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);

        $order = Order::query()->create([
            'customer_user_id' => $customer->id,
            'service_type' => 'storeOrder',
            'status' => 'offerSelected',
            'title' => 'اطلب من محل',
            'price_sar' => 50,
            'delivery_fee_sar' => 50,
            'purchases_amount_sar' => 0,
            'tax_sar' => 0,
            'discount_sar' => 0,
            'total_paid_sar' => 0,
            'payment_status' => 'unpaid',
        ]);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/customer/orders/{$order->public_id}")
            ->assertOk()
            ->assertJsonPath('data.tax_sar', '7.50')
            ->assertJsonPath('data.delivery_fee_sar', '50.00');

        $this->assertSame('7.50', number_format((float) $order->fresh()->tax_sar, 2, '.', ''));
    }

    public function test_unpaid_order_taxes_extra_place_fees_with_delivery(): void
    {
        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);

        $order = Order::query()->create([
            'customer_user_id' => $customer->id,
            'service_type' => 'storeOrder',
            'status' => 'offerSelected',
            'title' => 'اطلب من محل',
            'price_sar' => 1,
            'delivery_fee_sar' => 1,
            'extra_places_fee_sar' => 10,
            'purchases_amount_sar' => 3,
            'tax_sar' => 0,
            'discount_sar' => 0,
            'total_paid_sar' => 0,
            'payment_status' => 'unpaid',
        ]);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/customer/orders/{$order->public_id}")
            ->assertOk()
            ->assertJsonPath('data.tax_sar', '1.65');

        $this->assertSame('1.65', number_format((float) $order->fresh()->tax_sar, 2, '.', ''));
    }
}
