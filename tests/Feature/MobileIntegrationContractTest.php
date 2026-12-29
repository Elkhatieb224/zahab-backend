<?php

namespace Tests\Feature;

use App\Domain\Orders\ServiceType;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileIntegrationContractTest extends TestCase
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

    public function test_order_public_id_is_accepted_on_follow_up_routes(): void
    {
        [$customer, $captain] = $this->pair();

        Sanctum::actingAs($customer);
        $publicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            'title' => 'ظرف',
            'payload' => [
                'pickup_address' => 'الملقا',
                'delivery_address' => 'العليا',
                'pickup_lat' => 24.71,
                'pickup_lng' => 46.67,
                'delivery_lat' => 24.75,
                'delivery_lng' => 46.70,
            ],
        ])->assertCreated()->json('data.id');

        $this->getJson("/api/v1/customer/orders/{$publicId}")
            ->assertOk()
            ->assertJsonPath('data.id', $publicId)
            ->assertJsonPath('data.pickup_address', 'الملقا');

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$publicId}/offers", [
            'price_sar' => 22,
            'eta_minutes' => 12,
        ])->assertCreated();

        Sanctum::actingAs($customer);
        $offerId = Offer::query()->latest('id')->value('id');
        $this->postJson("/api/v1/customer/orders/{$publicId}/offers/{$offerId}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', 'offerSelected')
            ->assertJsonPath('data.price_sar', '22.00');

        Sanctum::actingAs($captain);
        $this->getJson('/api/v1/captain/orders/current')
            ->assertOk()
            ->assertJsonPath('data.id', $publicId);

        $this->postJson("/api/v1/captain/orders/{$publicId}/location", [
            'lat' => 24.81,
            'lng' => 46.61,
        ])->assertOk();

        Sanctum::actingAs($customer);
        $this->getJson("/api/v1/customer/orders/{$publicId}/location")->assertNotFound();
        $this->getJson("/api/v1/customer/orders/{$publicId}")->assertOk()->assertJsonMissingPath('data.latest_location');
    }

    public function test_admin_token_cannot_use_customer_or_captain_routes(): void
    {
        [$customer] = $this->pair();
        $customerToken = $customer->createToken('mobile:v0')->plainTextToken;
        $publicId = $this->withToken($customerToken)->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            ...self::PLACES,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated()->json('data.id');

        $adminToken = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ])->assertOk()->json('data.access_token');

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson("/api/v1/customer/orders/{$publicId}")
            ->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson('/api/v1/me')
            ->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson('/api/v1/captain/orders/demand')
            ->assertUnauthorized();
    }

    public function test_customer_cannot_read_another_customers_order(): void
    {
        [$customer] = $this->pair();
        $other = $this->customer('+966500009999');

        Sanctum::actingAs($customer);
        $publicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            ...self::PLACES,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($other);
        $this->getJson("/api/v1/customer/orders/{$publicId}")->assertForbidden();
    }

    public function test_second_accept_on_same_order_is_rejected(): void
    {
        [$customer, $captain] = $this->pair();
        $otherCaptain = $this->captain('+966500008888');

        Sanctum::actingAs($customer);
        $publicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            ...self::PLACES,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($captain);
        $first = $this->postJson("/api/v1/captain/orders/{$publicId}/offers", [
            'price_sar' => 20,
            'eta_minutes' => 10,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($otherCaptain);
        $this->postJson('/api/v1/captain/presence', ['presence' => 'online'])->assertOk();
        $second = $this->postJson("/api/v1/captain/orders/{$publicId}/offers", [
            'price_sar' => 18,
            'eta_minutes' => 9,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/offers/{$first}/accept")->assertOk();
        $this->postJson("/api/v1/customer/orders/{$publicId}/offers/{$second}/accept")->assertStatus(422);

        $this->assertSame(1, Order::query()->where('public_id', $publicId)->first()->assignment()->count());
        $this->assertSame('20.00', number_format((float) Order::query()->where('public_id', $publicId)->value('price_sar'), 2, '.', ''));
    }

    public function test_non_production_otp_is_four_digits_and_register_requires_verification(): void
    {
        $otp = $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+966500007777',
            'actor_type' => 'customer',
            'purpose' => 'register',
        ])->assertOk();

        $this->assertSame('1234', $otp->json('data.debug_code'));
        $this->assertSame(4, $otp->json('data.otp_length'));

        $this->postJson('/api/v1/auth/register', [
            'phone' => '+966500007777',
            'actor_type' => 'customer',
            'full_name' => 'عميل جديد',
            'password' => 'password123',
        ])->assertStatus(422)->assertJsonPath('error.code', 'otp_required');

        $verify = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '+966500007777',
            'actor_type' => 'customer',
            'purpose' => 'register',
            'code' => '1234',
        ])->assertOk();

        $this->postJson('/api/v1/auth/register', [
            'phone' => '+966500007777',
            'actor_type' => 'captain',
            'full_name' => 'كابتن جديد',
            'password' => 'password123',
            'vehicle_class' => 'bike',
            'verification_token' => $verify->json('data.verification_token'),
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/register', [
            'phone' => '+966500007777',
            'actor_type' => 'customer',
            'full_name' => 'عميل جديد',
            'password' => 'password123',
            'verification_token' => $verify->json('data.verification_token'),
        ])->assertCreated()->assertJsonPath('data.user.actor_type', 'customer');
    }

    public function test_login_accepts_local_saudi_mobile_format(): void
    {
        $this->customer('+966500001111');

        $this->postJson('/api/v1/auth/login', [
            'phone' => '0500001111',
            'actor_type' => 'customer',
            'password' => 'password12345',
        ])->assertOk()->assertJsonPath('data.user.phone', '+966500001111');
    }

    public function test_captain_rewards_and_bank_are_isolated_to_the_owner(): void
    {
        [$customer, $captain] = $this->pair();
        $other = $this->captain('+966500003333');

        \App\Models\DriverReward::query()->create([
            'captain_user_id' => $captain->id,
            'driver_type_snapshot' => 'independent',
            'category' => 'performance',
            'amount_sar' => 40,
            'reason' => 'مكافأة أداء',
            'approval_status' => 'approved',
            'posting_status' => 'posted',
            'approved_at' => now(),
        ]);
        \App\Models\BankAccount::query()->create([
            'captain_user_id' => $captain->id,
            'iban' => 'SA0380000000608010167519',
            'bank_name' => 'الراجحي',
            'status' => 'verified',
        ]);

        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/captain/rewards')->assertForbidden();

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/captain/rewards')
            ->assertOk()
            ->assertJsonPath('data.entries', []);
        $this->getJson('/api/v1/captain/bank-account')
            ->assertOk()
            ->assertJsonPath('data', null);

        Sanctum::actingAs($captain);
        $this->getJson('/api/v1/captain/rewards')
            ->assertOk()
            ->assertJsonPath('data.entries.0.amount_sar', '40.00');
        $this->getJson('/api/v1/captain/bank-account')
            ->assertOk()
            ->assertJsonPath('data.iban_last4', '7519');
    }

    public function test_captain_register_starts_kyc_as_draft(): void
    {
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+966500006666',
            'actor_type' => 'captain',
            'purpose' => 'register',
        ])->assertOk();

        $token = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '+966500006666',
            'actor_type' => 'captain',
            'purpose' => 'register',
            'code' => '1234',
        ])->json('data.verification_token');

        $this->postJson('/api/v1/auth/register', [
            'phone' => '+966500006666',
            'actor_type' => 'captain',
            'full_name' => 'كابتن',
            'vehicle_class' => 'car',
            'password' => 'password123',
            'verification_token' => $token,
        ])->assertCreated()
            ->assertJsonPath('data.user.captain.kyc_status', 'draft')
            ->assertJsonPath('data.next', 'kyc')
            ->assertJsonMissingPath('data.user.captain.national_id');
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function pair(): array
    {
        return [$this->customer('+966500001111'), $this->captain('+966500002222')];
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
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
            'presence' => 'online',
            'last_lat' => 24.72, 'last_lng' => 46.67, 'last_location_at' => now(),
            'approved_at' => now(),
        ]);

        return $user;
    }
}
