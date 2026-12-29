<?php

namespace Tests\Support;

use App\Models\Captain;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderSearchAttempt;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/**
 * Builds customers, captains and orders. All positions are north of one pickup point.
 */
trait RunsTrips
{
    private const PICKUP = [24.7100000, 46.6700000];

    private int $nextPhone = 1;

    protected function customer(): User
    {
        $user = $this->user('customer');
        Customer::query()->create(['user_id' => $user->id, 'full_name' => 'عميل سري']);
        WalletAccount::query()->create(['customer_user_id' => $user->id, 'balance_sar' => 0]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function captain(float $kmAway = 1, array $attributes = []): User
    {
        $user = $this->user('captain');
        Captain::query()->create([
            'user_id' => $user->id,
            'full_name' => 'كابتن '.$user->id,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
            'presence' => 'online',
            'approved_at' => now(),
            ...$this->at($kmAway),
            ...$attributes,
        ]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    protected function at(float $kmAway): array
    {
        return ['last_lat' => self::PICKUP[0] + $kmAway / 111.195, 'last_lng' => self::PICKUP[1], 'last_location_at' => now()];
    }

    protected function createOrder(User $customer, string $serviceType = 'deliverItem'): Order
    {
        $id = $this->as($customer)->postJson('/api/v1/customer/orders', [
            'service_type' => $serviceType,
            'pickup_address' => 'الملقا', 'pickup_lat' => self::PICKUP[0], 'pickup_lng' => self::PICKUP[1],
            'delivery_address' => 'العليا', 'delivery_lat' => 24.75, 'delivery_lng' => 46.70,
            'payload' => ['description' => 'ظرف', 'receiver_phone' => '0555555555'],
            'coupon_code' => 'SECRET10',
        ])->assertCreated()->json('data.id');

        return Order::query()->where('public_id', $id)->firstOrFail();
    }

    protected function offer(User $captain, Order $order, float $price = 20): TestResponse
    {
        return $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/offers", ['price_sar' => $price, 'eta_minutes' => 10]);
    }

    protected function accept(User $customer, Order $order, int $offerId): TestResponse
    {
        return $this->as($customer)->postJson("/api/v1/customer/orders/{$order->public_id}/offers/{$offerId}/accept");
    }

    /**
     * A new order already given to the captain.
     */
    protected function assigned(User $customer, User $captain, ?string $untilStatus = null): Order
    {
        $order = $this->createOrder($customer);
        $this->accept($customer, $order, $this->offer($captain, $order)->assertCreated()->json('data.id'))->assertOk();
        foreach (['picked-up', 'on-the-way'] as $step) {
            if ($untilStatus !== null) {
                $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/{$step}")->assertOk();
            }
        }

        return $order->refresh();
    }

    protected function deliver(User $customer, User $captain, Order $order): TestResponse
    {
        $code = $this->as($customer)->getJson("/api/v1/customer/orders/{$order->public_id}/delivery-code")->assertOk()->json('data.delivery_code');

        return $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/delivered", ['delivery_code' => $code]);
    }

    protected function attempt(Order $order): OrderSearchAttempt
    {
        return $order->latestSearchAttempt()->firstOrFail();
    }

    /**
     * Moves time forward and runs the minute scheduler, as cron does.
     */
    protected function wait(int $seconds): void
    {
        $this->travel($seconds)->seconds();
        $this->artisan('zahab:expire-offers')->assertSuccessful();
    }

    protected function setting(string $key, int|bool $value): void
    {
        Setting::query()->where('key', $key)->firstOrFail()->update(['value_json' => ['value' => $value]]);
    }

    protected function as(User $user): static
    {
        // The guard keeps the model, so a captain profile loaded earlier would be out of date.
        Sanctum::actingAs($user->fresh());

        return $this;
    }

    private function user(string $actorType): User
    {
        return User::query()->create([
            'actor_type' => $actorType,
            'phone' => '+9665'.str_pad((string) $this->nextPhone++, 8, '0', STR_PAD_LEFT),
            'status' => 'active',
            'password_hash' => 'password12345',
        ]);
    }
}
