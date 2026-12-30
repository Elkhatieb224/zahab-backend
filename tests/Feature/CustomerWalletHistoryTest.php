<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletAccount;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerWalletHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_history_shows_opening_balance_and_order_payment(): void
    {
        $customer = $this->customer(145.50);
        $order = Order::query()->create([
            'customer_user_id' => $customer->id,
            'service_type' => 'carPeople',
            'status' => 'delivered',
            'title' => 'نقل أفراد',
            'price_sar' => 85,
            'delivery_fee_sar' => 85,
            'purchases_amount_sar' => 0,
            'tax_sar' => 0,
            'discount_sar' => 0,
            'payment_status' => 'paid',
        ]);
        Payment::query()->create([
            'customer_user_id' => $customer->id,
            'order_id' => $order->id,
            'purpose' => 'order',
            'method' => 'mada',
            'amount_sar' => 85,
            'status' => 'captured',
            'provider' => 'stub',
        ]);

        Sanctum::actingAs($customer);
        $response = $this->getJson('/api/v1/customer/wallet')->assertOk();

        $response->assertJsonPath('data.balance_sar', '145.50');
        $titles = collect($response->json('data.transactions'))->pluck('title');
        $this->assertTrue($titles->contains('رصيد افتتاحي'));
        $this->assertTrue($titles->contains('دفع طلب'));

        $payment = collect($response->json('data.transactions'))->firstWhere('title', 'دفع طلب');
        $this->assertSame('payment', $payment['type']);
        $this->assertSame('85.00', $payment['amount_sar']);
        $this->assertSame(strtoupper(substr($order->public_id, -6)), $payment['order_number']);
        $this->assertStringContainsString('مدى', (string) $payment['subtitle']);
        $this->assertStringNotContainsString($order->public_id, (string) $payment['subtitle']);

        $this->getJson('/api/v1/customer/wallet')->assertOk();
        $this->assertSame(1, WalletTransaction::query()->where('customer_user_id', $customer->id)->count());
    }

    public function test_top_up_credits_wallet_and_appears_in_history(): void
    {
        $customer = $this->customer(145.50);
        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/customer/wallet/top-up', [
            'amount_sar' => 50,
            'method' => 'mada',
        ])->assertCreated()
            ->assertJsonPath('data.balance_sar', '195.50');

        $this->postJson('/api/v1/customer/wallet/top-up', [
            'amount_sar' => 75.5,
            'method' => 'card',
        ])->assertCreated()
            ->assertJsonPath('data.balance_sar', '271.00');

        $titles = collect($this->getJson('/api/v1/customer/wallet')->json('data.transactions'))->pluck('title');
        $this->assertTrue($titles->contains('شحن رصيد'));
        $this->assertSame('271.00', number_format((float) WalletAccount::query()->where('customer_user_id', $customer->id)->value('balance_sar'), 2, '.', ''));
    }

    public function test_customer_sees_available_coupons(): void
    {
        $customer = $this->customer(0);
        Coupon::query()->create([
            'code' => 'ZAHAB20',
            'name_ar' => 'خصم ترحيبي 20% على التوصيل',
            'discount_type' => 'percent',
            'discount_value' => 20,
            'max_discount_sar' => 25,
            'min_order_sar' => 30,
            'active' => true,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
        ]);
        Coupon::query()->create([
            'code' => 'OLD10',
            'name_ar' => 'كوبون منتهي',
            'discount_type' => 'fixed',
            'discount_value' => 10,
            'active' => true,
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->subDay(),
        ]);

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/customer/coupons')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'ZAHAB20')
            ->assertJsonPath('data.0.discount_type', 'percent');
    }

    private function customer(float $balance): User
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

        return $customer;
    }
}
