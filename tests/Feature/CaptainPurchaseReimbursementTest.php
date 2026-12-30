<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\EarningEntry;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Earnings\EarningService;
use App\Services\Withdrawals\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CaptainPurchaseReimbursementTest extends TestCase
{
    use RefreshDatabase;

    public function test_online_purchases_enter_the_wallet_apart_from_delivery_profit(): void
    {
        [$captain, $order] = $this->deliveredStoreOrder([
            'payment_status' => 'captured',
            'payment_method' => 'card',
            'total_paid_sar' => 4.15,
        ]);

        $fare = app(EarningService::class)->accrueOnDelivery($order->fresh());
        $this->assertNotNull($fare);
        $this->assertSame('fare', $fare->kind);

        $purchase = EarningEntry::query()
            ->where('order_id', $order->id)
            ->where('kind', 'purchases')
            ->first();
        $this->assertNotNull($purchase);
        $this->assertSame('3.00', number_format((float) $purchase->net_sar, 2, '.', ''));
        $this->assertSame('available', $purchase->status);
        $this->assertSame(
            number_format((float) $fare->net_sar + 3, 2, '.', ''),
            app(WithdrawalService::class)->availableSar($captain->id),
        );

        app(EarningService::class)->accrueOnDelivery($order->fresh());
        $this->assertSame(1, EarningEntry::query()->where('order_id', $order->id)->where('kind', 'purchases')->count());

        Sanctum::actingAs($captain);
        $earnings = $this->getJson('/api/v1/captain/earnings?range=day')->assertOk();
        $earnings->assertJsonPath('data.period_net_sar', number_format((float) $fare->net_sar, 2, '.', ''));
        $earnings->assertJsonPath('data.period_purchases_sar', '3.00');
        $earnings->assertJsonPath('data.period_purchases_cash_sar', '0.00');
        $earnings->assertJsonPath(
            'data.available_sar',
            number_format((float) $fare->net_sar + 3, 2, '.', ''),
        );
    }

    public function test_cash_purchases_stay_visible_and_are_not_added_to_the_wallet_twice(): void
    {
        [$captain, $order] = $this->deliveredStoreOrder([
            'payment_status' => 'unpaid',
            'payment_method' => 'cash',
            'total_paid_sar' => 0,
        ]);

        $fare = app(EarningService::class)->accrueOnDelivery($order->fresh());
        $purchase = EarningEntry::query()
            ->where('order_id', $order->id)
            ->where('kind', 'purchases')
            ->first();

        $this->assertNotNull($purchase);
        $this->assertSame('collected_cash', $purchase->status);
        $this->assertSame(
            number_format((float) $fare->net_sar, 2, '.', ''),
            app(WithdrawalService::class)->availableSar($captain->id),
        );

        Sanctum::actingAs($captain);
        $earnings = $this->getJson('/api/v1/captain/earnings?range=day')->assertOk();
        $earnings->assertJsonPath('data.period_purchases_sar', '0.00');
        $earnings->assertJsonPath('data.period_purchases_cash_sar', '3.00');
        $earnings->assertJsonPath('data.period_net_sar', number_format((float) $fare->net_sar, 2, '.', ''));
    }

    public function test_opening_earnings_credits_a_delivered_online_order_that_missed_reimbursement(): void
    {
        [$captain, $order] = $this->deliveredStoreOrder([
            'payment_status' => 'captured',
            'payment_method' => 'wallet',
            'total_paid_sar' => 4.15,
        ]);

        Sanctum::actingAs($captain);
        $this->getJson('/api/v1/captain/earnings?range=day')
            ->assertOk()
            ->assertJsonPath('data.period_purchases_sar', '3.00')
            ->assertJsonPath('data.available_sar', '3.00');

        $this->assertDatabaseHas('earning_entries', [
            'order_id' => $order->id,
            'kind' => 'purchases',
            'status' => 'available',
        ]);
    }

    /** @param  array<string, mixed>  $payment */
    private function deliveredStoreOrder(array $payment): array
    {
        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);

        $captain = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        Captain::query()->create([
            'user_id' => $captain->id,
            'full_name' => 'سائق المشتريات',
            'driver_type' => Captain::TYPE_INDEPENDENT,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
        ]);

        $order = Order::query()->create([
            'customer_user_id' => $customer->id,
            'service_type' => 'storeOrder',
            'title' => 'طلب بقالة',
            'status' => 'delivered',
            'purchases_amount_sar' => 3,
            'delivery_fee_sar' => 1,
            'price_sar' => 1,
            'completed_at' => now(),
            ...$payment,
        ]);
        $offer = Offer::query()->create([
            'order_id' => $order->id,
            'captain_user_id' => $captain->id,
            'price_sar' => 1,
            'eta_minutes' => 15,
            'courier_name_snapshot' => 'سائق',
            'status' => 'accepted',
        ]);
        Assignment::query()->create([
            'order_id' => $order->id,
            'offer_id' => $offer->id,
            'captain_user_id' => $captain->id,
            'assigned_at' => now()->subMinutes(20),
        ]);

        return [$captain, $order];
    }
}
