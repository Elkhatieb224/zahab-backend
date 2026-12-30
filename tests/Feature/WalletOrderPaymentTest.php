<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WalletOrderPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_payment_debits_balance_and_repeat_pay_does_not_charge_again(): void
    {
        [$customer, $order] = $this->payableOrder(145.50);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$order->public_id}/payments", [
            'method' => 'wallet',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'captured')
            ->assertJsonPath('data.method', 'wallet');

        $this->assertSame('47.75', number_format((float) WalletAccount::query()->where('customer_user_id', $customer->id)->value('balance_sar'), 2, '.', ''));
        $this->assertSame('12.75', number_format((float) $order->fresh()->tax_sar, 2, '.', ''));
        $this->assertSame('97.75', number_format((float) $order->fresh()->total_paid_sar, 2, '.', ''));
        $this->assertSame('captured', $order->fresh()->payment_status);

        $this->postJson("/api/v1/customer/orders/{$order->public_id}/payments", [
            'method' => 'wallet',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'captured');

        $this->assertSame('47.75', number_format((float) WalletAccount::query()->where('customer_user_id', $customer->id)->value('balance_sar'), 2, '.', ''));
    }

    public function test_wallet_payment_rejects_insufficient_balance(): void
    {
        [$customer, $order] = $this->payableOrder(20);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$order->public_id}/payments", [
            'method' => 'wallet',
        ])->assertStatus(422)
            ->assertJsonPath('error.message', 'رصيد المحفظة غير كافٍ');

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame('20.00', number_format((float) WalletAccount::query()->where('customer_user_id', $customer->id)->value('balance_sar'), 2, '.', ''));
    }

    /** @return array{0: User, 1: Order} */
    private function payableOrder(float $balance): array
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

        $order = Order::query()->create([
            'customer_user_id' => $customer->id,
            'service_type' => 'carPeople',
            'status' => 'onTheWay',
            'title' => 'نقل أفراد',
            'price_sar' => 85,
            'delivery_fee_sar' => 85,
            'purchases_amount_sar' => 0,
            'tax_sar' => 0,
            'discount_sar' => 0,
            'payment_status' => 'unpaid',
        ]);

        return [$customer, $order];
    }
}
