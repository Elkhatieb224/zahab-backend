<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerNotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_returns_order_target_and_can_mark_read(): void
    {
        $customer = $this->customer();
        $notification = AppNotification::query()->create([
            'user_id' => $customer->id,
            'title' => 'عرض جديد',
            'body' => 'وصلك عرض بقيمة 85.00 ر.س',
            'is_read' => false,
            'channel' => 'both',
            'category' => 'offers',
            'data_json' => ['order_id' => '01ORDERPUBLICID0000000001', 'offer_id' => 9],
            'created_at' => now(),
        ]);

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/customer/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.order_id', '01ORDERPUBLICID0000000001')
            ->assertJsonPath('data.0.category', 'offers')
            ->assertJsonPath('data.0.is_read', false);

        $this->postJson('/api/v1/customer/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.read', true);

        $this->assertTrue((bool) $notification->fresh()->is_read);
    }

    public function test_mark_all_read_clears_unread_notifications(): void
    {
        $customer = $this->customer();
        AppNotification::query()->create([
            'user_id' => $customer->id,
            'title' => 'تحديث حالة الطلب',
            'body' => 'أصبحت حالة طلبك: في الطريق',
            'is_read' => false,
            'channel' => 'both',
            'category' => 'orders',
            'data_json' => ['order_id' => '01ORDERPUBLICID0000000002', 'status' => 'onTheWay'],
            'created_at' => now(),
        ]);

        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/customer/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.read', true);

        $this->getJson('/api/v1/customer/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.is_read', true)
            ->assertJsonPath('data.0.order_id', '01ORDERPUBLICID0000000002');
    }

    private function customer(): User
    {
        $customer = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+9665'.random_int(10000000, 99999999),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $customer->id, 'full_name' => 'عميل']);

        return $customer;
    }
}
