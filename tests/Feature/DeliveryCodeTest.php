<?php

namespace Tests\Feature;

use App\Domain\Orders\ServiceType;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\EarningEntry;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeliveryCodeTest extends TestCase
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

    public function test_correct_code_delivers_and_wrong_code_does_not(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => '0000',
        ])->assertStatus(422)->assertJsonPath('error.code', 'delivery_code_invalid');

        $this->assertSame('onTheWay', Order::query()->where('public_id', $orderId)->value('status'));

        Sanctum::actingAs($customer);
        $code = $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")
            ->assertOk()
            ->json('data.delivery_code');

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => $code,
        ])->assertOk()->assertJsonPath('data.status', 'delivered');

        $order = Order::query()->where('public_id', $orderId)->first();
        $this->assertNotNull($order->completed_at);
        $this->assertNotNull($order->delivery_code_verified_at);
        $this->assertSame('verified', $order->delivery_verification_result);
        $this->assertNotNull($order->delivery_code_used_at);
    }

    public function test_five_wrong_codes_lock_the_delivery(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();
        Sanctum::actingAs($customer);
        $code = $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")->json('data.delivery_code');
        $wrong = $code === '0000' ? '1111' : '0000';

        Sanctum::actingAs($captain);
        foreach (range(1, 5) as $attempt) {
            $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", ['delivery_code' => $wrong])
                ->assertStatus(422)->assertJsonPath('error.code', 'delivery_code_invalid');
            $this->assertSame($attempt, Order::query()->where('public_id', $orderId)->value('delivery_code_attempts'));
        }

        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", ['delivery_code' => $code])->assertStatus(422);
        $this->assertSame('onTheWay', Order::query()->where('public_id', $orderId)->value('status'));
    }

    public function test_used_code_cannot_deliver_twice(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();

        Sanctum::actingAs($customer);
        $code = $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")->json('data.delivery_code');

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => $code,
        ])->assertOk();

        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => $code,
        ])->assertStatus(422)->assertJsonPath('error.code', 'delivery_code_used');

        $this->assertSame(1, Order::query()->where('public_id', $orderId)->where('status', 'delivered')->count());
        $this->assertSame(1, EarningEntry::query()->where('order_id', Order::query()->where('public_id', $orderId)->value('id'))->count());
    }

    public function test_other_captain_and_customer_cannot_deliver(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();
        $other = $this->captain('+966500009999');

        Sanctum::actingAs($customer);
        $code = $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")->json('data.delivery_code');

        Sanctum::actingAs($other);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => $code,
        ])->assertForbidden();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => $code,
        ])->assertForbidden();

        $this->assertSame('onTheWay', Order::query()->where('public_id', $orderId)->value('status'));
    }

    public function test_other_customer_cannot_read_delivery_code(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();
        $other = $this->customer('+966500008888');

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")->assertForbidden();

        Sanctum::actingAs($captain);
        $this->getJson("/api/v1/captain/orders/{$orderId}")
            ->assertOk()
            ->assertJsonMissingPath('data.delivery_code');
    }

    public function test_ineligible_or_missing_order_is_rejected_and_status_stays(): void
    {
        [$customer, $captain] = [$this->customer('+966500001111'), $this->captain('+966500002222')];

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::CarPeople->value,
            'title' => 'مشوار',
            ...self::PLACES,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => '1234',
        ])->assertForbidden();

        $this->postJson('/api/v1/captain/orders/01MISSINGORDERID000000000/delivered', [
            'delivery_code' => '1234',
        ])->assertNotFound();

        Sanctum::actingAs($customer);
        $offerId = $this->acceptTrip($customer, $captain, $orderId);

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => '1234',
        ])->assertStatus(422)->assertJsonPath('error.code', 'delivery_not_ready');

        $this->assertSame('offerSelected', Order::query()->where('public_id', $orderId)->value('status'));
        $this->assertNotNull($offerId);
    }

    public function test_expired_code_is_rejected(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();

        Order::query()->where('public_id', $orderId)->update([
            'delivery_code_expires_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'delivery_code_unavailable');

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", [
            'delivery_code' => '1234',
        ])->assertStatus(422)->assertJsonPath('error.code', 'delivery_code_expired');

        $this->assertSame('onTheWay', Order::query()->where('public_id', $orderId)->value('status'));
    }

    public function test_paid_order_can_skip_the_code_after_five_minutes(): void
    {
        [, $captain, $orderId] = $this->tripReadyForDelivery();
        Order::query()->where('public_id', $orderId)->update([
            'payment_status' => 'captured',
            'status_changed_at' => now()->subMinutes(5),
        ]);

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered")
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered');

        $this->assertSame('skipped_paid', Order::query()->where('public_id', $orderId)->value('delivery_verification_result'));
    }

    public function test_paid_order_still_needs_the_code_before_five_minutes(): void
    {
        [, $captain, $orderId] = $this->tripReadyForDelivery();
        Order::query()->where('public_id', $orderId)->update([
            'payment_status' => 'captured',
            'status_changed_at' => now()->subMinutes(4),
        ]);

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/delivered")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'delivery_code_required');
    }

    public function test_delivery_without_code_is_rejected(): void
    {
        [, $captain, $orderId] = $this->tripReadyForDelivery();

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/status", [
            'status' => 'delivered',
        ])->assertStatus(422)->assertJsonPath('error.code', 'delivery_code_required');

        $this->assertSame('onTheWay', Order::query()->where('public_id', $orderId)->value('status'));
    }

    public function test_second_delivery_request_does_not_create_a_second_completion(): void
    {
        [$customer, $captain, $orderId] = $this->tripReadyForDelivery();

        Sanctum::actingAs($customer);
        $code = $this->getJson("/api/v1/customer/orders/{$orderId}/delivery-code")->json('data.delivery_code');

        Sanctum::actingAs($captain);
        $first = $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", ['delivery_code' => $code]);
        $second = $this->postJson("/api/v1/captain/orders/{$orderId}/delivered", ['delivery_code' => $code]);

        $first->assertOk();
        $second->assertStatus(422);
        $this->assertSame('delivered', Order::query()->where('public_id', $orderId)->value('status'));
        $this->assertSame(1, EarningEntry::query()->count());

        Sanctum::actingAs($captain);
        $this->getJson("/api/v1/captain/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.id', $orderId)
            ->assertJsonPath('data.status', 'delivered');
    }

    /**
     * @return array{0: User, 1: User, 2: string}
     */
    private function tripReadyForDelivery(): array
    {
        $customer = $this->customer('+9665'.random_int(10000000, 99999999));
        $captain = $this->captain('+9665'.random_int(10000000, 99999999));

        Sanctum::actingAs($customer);
        $orderId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::CarPeople->value,
            'title' => 'مشوار تحقق',
            ...self::PLACES,
        ])->assertCreated()->json('data.id');

        $this->acceptTrip($customer, $captain, $orderId);

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/picked-up")->assertOk();
        $this->postJson("/api/v1/captain/orders/{$orderId}/on-the-way")->assertOk();

        return [$customer, $captain, $orderId];
    }

    private function acceptTrip(User $customer, User $captain, string $orderId): int
    {
        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$orderId}/offers", [
            'price_sar' => 85,
            'eta_minutes' => 12,
        ])->assertCreated();

        $offerId = (int) Offer::query()->latest('id')->value('id');

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$orderId}/offers/{$offerId}/accept")
            ->assertOk()
            ->assertJsonPath('data.price_sar', '85.00');

        return $offerId;
    }

    private function customer(string $phone): User
    {
        $user = User::query()->create([
            'actor_type' => 'customer',
            'phone' => $phone,
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Customer::query()->create(['user_id' => $user->id, 'full_name' => 'عميل']);
        WalletAccount::query()->create(['customer_user_id' => $user->id, 'balance_sar' => 0]);

        return $user;
    }

    private function captain(string $phone): User
    {
        $user = User::query()->create([
            'actor_type' => 'captain',
            'phone' => $phone,
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
        Captain::query()->create([
            'user_id' => $user->id,
            'full_name' => 'كابتن',
            'vehicle_class' => 'car',
            'kyc_status' => 'approved',
            'presence' => 'online',
            'last_lat' => 24.72, 'last_lng' => 46.67, 'last_location_at' => now(),
            'approved_at' => now(),
        ]);

        return $user;
    }
}
