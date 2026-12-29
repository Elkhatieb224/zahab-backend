<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerCurrentOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_orders_hide_finished_and_expired_searches(): void
    {
        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966511119999',
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);

        $active = $this->order($customer, 'onTheWay', 'نقل أفراد', now());
        $done = $this->order($customer, 'completed', 'وجبة مكتملة', now()->subDay());
        $stale = $this->order($customer, 'waiting_offers', 'بحث منتهٍ', now()->subHour());

        Sanctum::actingAs($customer);

        $current = $this->getJson('/api/v1/customer/orders?tab=current')->assertOk()->json('data');
        $ids = collect($current)->pluck('id');

        $this->assertTrue($ids->contains($active->public_id));
        $this->assertFalse($ids->contains($done->public_id));
        $this->assertFalse($ids->contains($stale->public_id));
        $this->assertSame('cancelled', $stale->fresh()->status);

        $completed = collect($this->getJson('/api/v1/customer/orders?tab=completed')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($completed->contains($done->public_id));
    }

    private function order(User $customer, string $status, string $title, $createdAt): Order
    {
        $order = Order::query()->create([
            'customer_user_id' => $customer->id,
            'service_type' => 'deliverItem',
            'status' => $status,
            'title' => $title,
            'payment_status' => 'unpaid',
        ]);
        $order->forceFill(['created_at' => $createdAt])->save();

        return $order->fresh();
    }
}
