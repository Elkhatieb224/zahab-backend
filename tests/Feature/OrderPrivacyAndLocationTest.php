<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Captain;
use App\Models\Order;
use App\Models\OrderLocation;
use App\Models\OrderTripPoint;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class OrderPrivacyAndLocationTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    private User $customer;

    private User $captain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Captain::query()->update(['presence' => 'offline']);
        $this->customer = $this->customer();
        $this->captain = $this->captain(1);
    }

    public function test_a_bidder_sees_the_trip_but_not_the_customer_or_other_offers(): void
    {
        $order = $this->createOrder($this->customer);
        $this->offer($this->captain(2), $order, 77.77)->assertCreated();

        $this->as($this->captain);
        foreach (["/api/v1/captain/orders/{$order->public_id}", '/api/v1/captain/orders/demand'] as $url) {
            $body = $this->getJson($url)->assertOk()->assertSee('24.71')->getContent();
            foreach (['عميل سري', $this->customer->phone, '0555555555', 'SECRET10', '77.77', 'offers_count', 'customer'] as $secret) {
                $this->assertStringNotContainsString(json_encode($secret), $body, $url);
                $this->assertStringNotContainsString($secret, json_decode('"'.addcslashes($body, '"').'"') ?? $body, $url);
            }
        }
    }

    public function test_the_phone_is_shown_only_while_the_captain_carries_out_the_order(): void
    {
        $order = $this->assigned($this->customer, $this->captain, 'onTheWay');
        $url = "/api/v1/captain/orders/{$order->public_id}";

        $this->as($this->captain)->getJson($url)->assertOk()
            ->assertJsonPath('data.customer.phone', $this->customer->phone)
            ->assertJsonMissingPath('data.offers')
            ->assertJsonMissingPath('data.coupon_code');
        $this->deliver($this->customer, $this->captain, $order)->assertOk();
        $this->as($this->captain)->getJson($url)->assertOk()->assertJsonPath('data.customer.phone', null);
    }

    public function test_direct_calls_for_someone_elses_order_are_refused(): void
    {
        $order = $this->assigned($this->customer, $this->captain);
        $id = $order->public_id;

        $this->as($this->captain(1));
        $this->getJson("/api/v1/captain/orders/{$id}")->assertForbidden();
        $this->getJson("/api/v1/captain/orders/{$id}/messages")->assertForbidden();
        $this->postJson("/api/v1/captain/orders/{$id}/location", ['lat' => 24.7, 'lng' => 46.6])->assertForbidden();
        $this->postJson("/api/v1/captain/orders/{$id}/picked-up")->assertForbidden();
        $this->getJson("/api/v1/customer/orders/{$id}")->assertForbidden();

        $this->as($this->customer());
        foreach (['', '/offers', '/messages', '/delivery-code'] as $path) {
            $this->getJson("/api/v1/customer/orders/{$id}{$path}")->assertForbidden();
        }
        $this->postJson("/api/v1/customer/orders/{$id}/cancel")->assertForbidden();
        $this->postJson("/api/v1/customer/orders/{$id}/resend")->assertForbidden();
    }

    public function test_the_customer_never_gets_the_captains_position(): void
    {
        $order = $this->assigned($this->customer, $this->captain);
        $this->send($this->captain, $order, 24.123456)->assertOk();

        $this->as($this->customer);
        foreach (['/api/v1/customer/orders', "/api/v1/customer/orders/{$order->public_id}", "/api/v1/customer/orders/{$order->public_id}/offers"] as $url) {
            $this->getJson($url)->assertOk()->assertDontSee('24.123456')->assertDontSee('latest_location');
        }
        $this->getJson("/api/v1/customer/orders/{$order->public_id}/location")->assertNotFound();
    }

    public function test_one_row_is_updated_and_the_trip_ends_are_kept(): void
    {
        $order = $this->assigned($this->customer, $this->captain, 'onTheWay');
        foreach ([24.72, 24.73, 24.74] as $lat) {
            $this->travel(20)->seconds();
            $this->send($this->captain, $order, $lat)->assertOk();
        }

        $row = OrderLocation::query()->where('order_id', $order->id)->sole();
        $this->assertSame('24.7400000', $row->lat);
        $this->assertSame(24.74, Captain::query()->find($this->captain->id)->last_lat);

        $this->deliver($this->customer, $this->captain, $order)->assertOk();
        $this->assertNull($order->refresh()->latestLocation);
        $this->assertSame(['start', 'end'], $this->points($order)->pluck('kind')->all());
        $this->assertSame(24.74, $this->points($order)->last()->lat);
        $this->send($this->captain, $order, 24.75)->assertForbidden();
    }

    public function test_old_future_and_out_of_order_positions_are_refused(): void
    {
        $order = $this->assigned($this->customer, $this->captain);
        $this->travel(1)->minutes();
        $this->send($this->captain, $order, 24.72, now())->assertOk();

        $this->send($this->captain, $order, 24.73, now()->subSeconds(30))->assertStatus(422);
        $this->send($this->captain, $order, 24.73, now()->subMinutes(10))->assertStatus(422);
        $this->send($this->captain, $order, 24.73, now()->addMinutes(5))->assertStatus(422);
        $this->assertSame('24.7200000', $order->refresh()->latestLocation->lat);
        // The phone may send its own time zone.
        $this->travel(20)->seconds();
        $this->send($this->captain, $order, 24.74, now()->setTimezone('Asia/Riyadh'))->assertOk();
        $this->assertTrue($order->refresh()->latestLocation->recorded_at->diffInSeconds(now(), true) < 2);
    }

    public function test_reassignment_archives_the_old_position_and_follows_the_new_captain(): void
    {
        $order = $this->assigned($this->customer, $this->captain);
        $this->send($this->captain, $order, 24.72)->assertOk();
        $new = $this->captain(5);

        app(OrderService::class)->reassign($order, $new->captain, AdminUser::query()->value('id'), 'اختبار');

        $this->assertNull($order->refresh()->latestLocation);
        $this->send($this->captain, $order, 24.99)->assertForbidden();
        $this->as($this->captain)->getJson("/api/v1/captain/orders/{$order->public_id}")->assertForbidden();

        $this->send($new, $order, 24.76)->assertOk();
        $this->assertSame($new->id, $order->refresh()->latestLocation->captain_user_id);
        $this->assertSame(2, OrderLocation::query()->where('order_id', $order->id)->count());
        $this->assertSame(
            [[$this->captain->id, 'start'], [$this->captain->id, 'handover'], [$new->id, 'start']],
            $this->points($order)->map(fn ($p) => [$p->captain_user_id, $p->kind])->all(),
        );
    }

    public function test_trip_and_availability_positions_expire_separately(): void
    {
        $this->assigned($this->customer, $this->captain, 'onTheWay');
        $free = $this->captain(1);
        $this->travel(6)->minutes();

        $this->as($this->captain)->getJson('/api/v1/captain/state')->assertJsonPath('data.availability', 'location_stale');
        $this->as($free)->getJson('/api/v1/captain/state')->assertJsonPath('data.availability', 'available');
        $order = $this->createOrder($this->customer());
        $this->assertSame([$free->id], $this->attempt($order)->recipients()->pluck('captain_user_id')->all());
    }

    public function test_the_app_gets_the_real_presence_and_tracking_limits(): void
    {
        $this->setting('tracking.min_distance_m', 250);
        $this->as($this->captain)->postJson('/api/v1/captain/presence', ['presence' => 'busy'])->assertStatus(422);
        $this->postJson('/api/v1/captain/presence', ['presence' => 'offline'])->assertOk()->assertJsonPath('data.presence', 'offline');
        $this->postJson('/api/v1/captain/location', ['lat' => 24.7, 'lng' => 46.6])->assertStatus(422);

        $this->as($this->captain)->getJson('/api/v1/captain/state')->assertOk()
            ->assertJsonPath('data.presence', 'offline')
            ->assertJsonPath('data.tracking.min_distance_m', 250)
            ->assertJsonPath('data.current_order', null);
    }

    public function test_a_position_update_uses_few_queries(): void
    {
        $order = $this->assigned($this->customer, $this->captain);
        $this->send($this->captain, $order, 24.72)->assertOk();
        $this->travel(20)->seconds();
        $this->as($this->captain);

        DB::enableQueryLog();
        $this->postJson("/api/v1/captain/orders/{$order->public_id}/location", ['lat' => 24.73, 'lng' => 46.67])->assertOk();
        $writes = collect(DB::getQueryLog())->filter(fn (array $q) => preg_match('/^(insert|update)/i', $q['query']));

        $this->assertCount(2, $writes, $writes->pluck('query')->implode("\n"));
        $this->assertLessThanOrEqual(10, count(DB::getQueryLog()));
    }

    public function test_admin_position_correction_needs_an_assigned_captain(): void
    {
        $this->actingAs(AdminUser::query()->firstOrFail(), 'admin');
        $order = $this->createOrder($this->customer);
        $this->actingAs(AdminUser::query()->firstOrFail(), 'admin');

        $this->post(route('admin.orders.locations.store', $order), ['lat' => 24.7, 'lng' => 46.6])->assertSessionHasErrors();
        $this->assertSame(0, OrderLocation::query()->where('order_id', $order->id)->count());
    }

    private function send(User $captain, Order $order, float $lat, ?\DateTimeInterface $at = null)
    {
        return $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/location", array_filter([
            'lat' => $lat, 'lng' => 46.67, 'recorded_at' => $at?->format(DATE_ATOM),
        ]));
    }

    private function points(Order $order)
    {
        return OrderTripPoint::query()->where('order_id', $order->id)->orderBy('id')->get();
    }
}
