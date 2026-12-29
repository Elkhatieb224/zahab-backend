<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AppNotification;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderSearchAttempt;
use App\Models\OrderSearchRecipient;
use App\Services\Dispatch\OrderDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class OrderDispatchTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // Demo captains must not take part.
        Captain::query()->update(['presence' => 'offline']);
        $this->freezeSecond();
    }

    public function test_only_eligible_captains_nearby_receive_the_order(): void
    {
        $near = $this->captain(3);
        $edge = $this->captain(9.9);
        $this->captain(10.2);
        $this->captain(1, ['last_location_at' => now()->subMinutes(31)]);
        $this->captain(1, ['presence' => 'offline']);
        $this->captain(1, ['kyc_status' => 'in_review']);
        $car = $this->captain(1, ['vehicle_class' => 'car']);
        $this->captain(1, ['last_lat' => null, 'last_lng' => null, 'last_location_at' => null]);
        $this->captain(1)->update(['status' => 'suspended']);

        $order = $this->createOrder($this->customer());

        $this->assertSame([$car->id, $near->id, $edge->id], $this->recipients($order));
        $this->assertSame(3, AppNotification::query()->where('category', 'new_order')->count());
        $recipient = OrderSearchRecipient::query()->where('captain_user_id', $near->id)->sole();
        $this->assertEqualsWithDelta(3.0, (float) $recipient->distance_km, 0.01);
        $this->assertNotNull($recipient->notification_id);
    }

    public function test_car_captains_receive_every_order_and_bikes_skip_car_orders(): void
    {
        $bike = $this->captain(1);
        $car = $this->captain(1, ['vehicle_class' => 'car']);
        $customer = $this->customer();

        $parcel = $this->createOrder($customer);
        $this->assertEqualsCanonicalizing([$bike->id, $car->id], $this->recipients($parcel));
        $this->as($car)->getJson('/api/v1/captain/orders/demand')->assertOk()->assertJsonCount(1, 'data');
        $this->offer($car, $parcel)->assertCreated();

        $ride = $this->createOrder($customer, 'carPeople');
        $this->assertSame([$car->id], $this->recipients($ride));
        $bikeDemand = $this->as($bike)->getJson('/api/v1/captain/orders/demand')->assertOk()->json('data');
        $this->assertSame([$parcel->public_id], array_column($bikeDemand, 'id'));
        $this->offer($bike, $ride)->assertStatus(422);
        $this->as($car)->getJson('/api/v1/captain/orders/demand')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_circle_widens_by_stage_up_to_the_maximum(): void
    {
        $this->captain(12);
        $this->captain(28);
        $this->captain(31);
        $order = $this->createOrder($this->customer());
        $this->assertSame([], $this->recipients($order));

        $radii = [];
        $reached = [];
        foreach (range(1, 6) as $stage) {
            $this->wait(60);
            $radii[] = $this->attempt($order)->current_radius_km;
            $reached[] = count($this->recipients($order));
        }

        $this->assertSame([15, 20, 25, 30, 30, 30], $radii);
        $this->assertSame([1, 1, 1, 2, 2, 2], $reached);
    }

    public function test_the_circle_stays_when_expansion_is_off_or_an_offer_is_waiting(): void
    {
        $captain = $this->captain(2);
        $withOffer = $this->createOrder($this->customer());
        $this->offer($captain, $withOffer)->assertCreated();
        $this->wait(60);
        $this->assertSame(10, $this->attempt($withOffer)->current_radius_km);

        $this->setting('dispatch.expansion_enabled', false);
        $fixed = $this->createOrder($this->customer());
        $this->wait(60);
        $this->assertSame(10, $this->attempt($fixed)->current_radius_km);
        $this->assertSame(2, $this->attempt($fixed)->stage);
    }

    public function test_every_stage_looks_again_and_never_sends_twice(): void
    {
        $first = $this->captain(1);
        $offline = $this->captain(1, ['presence' => 'offline']);
        $far = $this->captain(80);
        $order = $this->createOrder($this->customer());
        $this->assertSame([$first->id], $this->recipients($order));

        $this->as($offline)->postJson('/api/v1/captain/presence', ['presence' => 'online'])->assertOk();
        $far->captain->update($this->at(2));
        $this->wait(60);
        $this->assertSame([$first->id, $offline->id, $far->id], $this->recipients($order));

        // Late jobs and the scheduler repeat the same stage.
        $dispatch = app(OrderDispatchService::class);
        $dispatch->advance($this->attempt($order)->id);
        $dispatch->advance($this->attempt($order)->id);
        $this->wait(60);

        $this->assertCount(3, $this->recipients($order));
        $this->assertSame(1, AppNotification::query()->where('user_id', $first->id)->where('category', 'new_order')->count());
        $this->assertSame(3, $this->attempt($order)->stage);
    }

    public function test_the_list_follows_range_and_presence_and_records_who_saw_it(): void
    {
        $order = $this->createOrder($this->customer());
        $near = $this->captain(4);
        $far = $this->captain(20);

        $this->as($near)->getJson('/api/v1/captain/orders/demand')->assertOk()
            ->assertJsonPath('data.0.id', $order->public_id)
            ->assertJsonPath('data.0.distance_km', 4)
            ->assertJsonPath('meta.availability.can_receive_orders', true);
        $this->as($far)->getJson('/api/v1/captain/orders/demand')->assertOk()->assertJsonCount(0, 'data');
        $this->offer($far, $order)->assertStatus(422);

        // Seen in the list, so the next stage does not push it again.
        $this->wait(60);
        $this->assertSame('list', OrderSearchRecipient::query()->where('captain_user_id', $near->id)->sole()->channel);
        $this->assertSame(0, AppNotification::query()->where('user_id', $near->id)->count());

        $this->as($near)->postJson('/api/v1/captain/presence', ['presence' => 'offline'])->assertOk();
        $this->as($near)->getJson('/api/v1/captain/orders/demand')->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.availability.availability', 'offline');
        $this->offer($near, $order)->assertStatus(422);
    }

    public function test_an_old_location_hides_the_captain_without_turning_them_offline(): void
    {
        $captain = $this->captain(1, ['last_location_at' => now()->subHour()]);
        $order = $this->createOrder($this->customer());
        $this->as($captain)->getJson('/api/v1/captain/state')->assertOk()
            ->assertJsonPath('data.presence', 'online')
            ->assertJsonPath('data.availability', 'location_stale');
        $this->offer($captain, $order)->assertStatus(422);

        $this->as($captain)->postJson('/api/v1/captain/location', ['lat' => self::PICKUP[0], 'lng' => self::PICKUP[1]])
            ->assertOk()->assertJsonPath('data.availability', 'available');
        $this->wait(60);

        $this->assertSame([$captain->id], $this->recipients($order));
    }

    public function test_no_captains_and_no_offers_end_with_different_messages(): void
    {
        $lonely = $this->createOrder($customer = $this->customer());
        $this->wait(900);
        $this->as($customer)->getJson("/api/v1/customer/orders/{$lonely->public_id}")
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.search.outcome', OrderSearchAttempt::NO_DRIVERS)
            ->assertJsonPath('data.search.can_resend', true);

        $this->captain(1);
        $ignored = $this->createOrder($customer);
        $this->wait(900);
        $this->as($customer)->getJson("/api/v1/customer/orders/{$ignored->public_id}")
            ->assertJsonPath('data.search.outcome', OrderSearchAttempt::NO_OFFERS)
            ->assertJsonPath('data.search.message', 'لم يتقدم أي سائق بعرض على طلبك');
        $ignored->refresh();
        $this->assertSame('system', $ignored->cancelled_by_actor);
        $this->assertNotNull($ignored->cancelled_at);
    }

    public function test_reading_an_overdue_order_ends_it_without_the_scheduler(): void
    {
        $order = $this->createOrder($customer = $this->customer());
        $this->travel(16)->minutes();

        $this->as($customer)->getJson('/api/v1/customer/orders')->assertOk()->assertJsonCount(0, 'data');
        $this->assertSame('cancelled', $order->refresh()->status);
    }

    public function test_an_offer_cannot_be_accepted_after_the_deadline_and_stays_in_history(): void
    {
        $captain = $this->captain(1);
        $order = $this->createOrder($customer = $this->customer());
        $offerId = $this->offer($captain, $order)->json('data.id');

        $this->travel(15)->minutes();
        $this->accept($customer, $order, $offerId)->assertStatus(422);
        $this->wait(1);

        $offer = Offer::query()->findOrFail($offerId);
        $this->assertSame(['expired', OrderSearchAttempt::OFFERS_EXPIRED], [$offer->status, $offer->closed_reason]);
        $this->assertSame('cancelled', $order->refresh()->status);
    }

    public function test_accepting_closes_the_other_offers_and_the_deadline_no_longer_matters(): void
    {
        [$winner, $loser] = [$this->captain(1), $this->captain(2)];
        $order = $this->createOrder($customer = $this->customer());
        $winnerOffer = $this->offer($winner, $order)->json('data.id');
        $loserOffer = $this->offer($loser, $order)->json('data.id');
        $this->accept($customer, $order, $winnerOffer)->assertOk();
        $attempt = $this->attempt($order);
        $this->assertSame([OrderSearchAttempt::ACCEPTED, null], [$attempt->status, $attempt->open_order_id]);

        $this->wait(3600);
        $this->assertFalse(app(OrderDispatchService::class)->expire($attempt->id));

        $this->assertSame('offerSelected', $order->refresh()->status);
        $this->assertSame('rejected', Offer::query()->find($loserOffer)->status);
        $this->accept($customer, $order, $loserOffer)->assertStatus(422);
    }

    public function test_resend_opens_a_new_attempt_with_current_settings_and_keeps_the_old_one(): void
    {
        $captain = $this->captain(1);
        $order = $this->createOrder($customer = $this->customer());
        $oldOffer = $this->offer($captain, $order)->json('data.id');
        $first = $this->attempt($order);
        $this->wait(900);
        $this->setting('dispatch.initial_radius_km', 7);
        $captain->captain->update($this->at(1));

        $this->as($customer)->postJson("/api/v1/customer/orders/{$order->public_id}/resend")->assertOk()
            ->assertJsonPath('data.id', $order->public_id)
            ->assertJsonPath('data.status', 'waitingOffers')
            ->assertJsonPath('data.search.attempt_no', 2)
            ->assertJsonCount(0, 'data.offers');
        // A second tap does not open a third attempt.
        $this->postJson("/api/v1/customer/orders/{$order->public_id}/resend")->assertOk()->assertJsonPath('data.search.attempt_no', 2);

        $this->assertSame(7, $this->attempt($order)->initial_radius_km);
        $this->assertSame([$captain->id], $this->recipients($order));
        $this->assertSame(2, OrderSearchRecipient::query()->where('captain_user_id', $captain->id)->count());

        // The old attempt cannot end the new one, and its offer cannot be accepted.
        $this->assertFalse(app(OrderDispatchService::class)->expire($first->id));
        $this->assertSame('waitingOffers', $order->refresh()->status);
        $this->accept($customer, $order, $oldOffer)->assertStatus(422);
        $this->assertSame('expired', Offer::query()->find($oldOffer)->status);
        $this->accept($customer, $order, $this->offer($captain, $order)->assertCreated()->json('data.id'))->assertOk();
    }

    public function test_customer_cancel_stops_the_search_and_cannot_be_resent(): void
    {
        $captain = $this->captain(1);
        $order = $this->createOrder($customer = $this->customer());
        $offerId = $this->offer($captain, $order)->json('data.id');

        $this->as($customer)->postJson("/api/v1/customer/orders/{$order->public_id}/cancel", ['reason' => 'changed_mind'])->assertOk()
            ->assertJsonPath('data.search.can_resend', false);

        $order->refresh();
        $this->assertSame(['changed_mind', 'customer', $customer->id], [$order->cancel_reason, $order->cancelled_by_actor, $order->cancelled_by_user_id]);
        $this->assertSame('rejected', Offer::query()->find($offerId)->status);
        $late = $this->captain(1);
        $this->wait(60);
        $this->assertNotContains($late->id, $this->recipients($order));
        $this->as($late)->getJson('/api/v1/captain/orders/demand')->assertJsonCount(0, 'data');
        $this->offer($late, $order)->assertStatus(422);
        $this->as($customer)->postJson("/api/v1/customer/orders/{$order->public_id}/resend")->assertStatus(422);
    }

    public function test_an_order_needs_real_coordinates_and_addresses(): void
    {
        $order = ['service_type' => 'deliverItem', 'pickup_address' => 'أ', 'delivery_address' => 'ب'];
        $this->as($this->customer());

        $this->postJson('/api/v1/customer/orders', $order)->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['pickup_lat', 'delivery_lat']]]);
        $points = ['pickup_lat' => 0, 'pickup_lng' => 0, 'delivery_lat' => 24.7, 'delivery_lng' => 46.6];
        $this->postJson('/api/v1/customer/orders', $order + $points)->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['pickup_lat']]]);

        $shop = ['service_type' => 'storeOrder', 'delivery_address' => 'ب', 'delivery_lat' => 24.7, 'delivery_lng' => 46.6];
        $this->postJson('/api/v1/customer/orders', $shop)->assertCreated();
        $this->assertSame(1, Order::query()->where('customer_user_id', auth()->id())->count());

        // The captain picks the nearest shop, so the search starts from the delivery point.
        $errand = ['service_type' => 'deliverItem', 'delivery_address' => 'ب', 'delivery_lat' => 24.7, 'delivery_lng' => 46.6];
        $id = $this->postJson('/api/v1/customer/orders', $errand)->assertCreated()->json('data.id');
        $attempt = $this->attempt(Order::query()->where('public_id', $id)->firstOrFail());
        $this->assertEqualsWithDelta(24.7, $attempt->center_lat, 0.0001);
        $this->assertEqualsWithDelta(46.6, $attempt->center_lng, 0.0001);
    }

    public function test_orders_waiting_before_the_upgrade_join_the_search(): void
    {
        $order = $this->createOrder($this->customer());
        OrderSearchRecipient::query()->delete();
        OrderSearchAttempt::query()->delete();

        $this->wait(60);
        $this->assertSame(1, $this->attempt($order)->attempt_no);
        $this->wait(840);
        $this->assertSame('cancelled', $order->refresh()->status);
    }

    public function test_admin_settings_are_checked_together_and_used_by_the_next_order(): void
    {
        $this->actingAs(AdminUser::query()->firstOrFail(), 'admin');
        $save = fn (array $values) => $this->post(route('admin.settings.update'), ['settings' => $values]);

        $save(['dispatch.initial_radius_km' => 40])->assertSessionHasErrors('dispatch.max_radius_km');
        $save(['dispatch.radius_step_km' => 0])->assertSessionHasErrors('dispatch.radius_step_km');
        $save(['dispatch.stage_seconds' => 'abc'])->assertSessionHasErrors('dispatch.stage_seconds');
        $save(['dispatch.location_ttl_trip_minutes' => 1])->assertSessionHasErrors('dispatch.location_ttl_trip_minutes');
        $save(['dispatch.initial_radius_km' => 12, 'offer_window_minutes' => 5, 'dispatch.expansion_enabled' => 'false'])->assertSessionHasNoErrors();
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('إعدادات البحث عن السائقين');

        $attempt = $this->attempt($this->createOrder($this->customer()));
        $this->assertSame([12, false], [$attempt->initial_radius_km, $attempt->expansion_enabled]);
        $this->assertSame(300, (int) $attempt->started_at->diffInSeconds($attempt->expires_at));
    }

    public function test_admin_sees_the_attempts_and_can_filter_captains_on_a_trip(): void
    {
        $captain = $this->captain(1);
        $order = $this->assigned($this->customer(), $captain);
        $this->actingAs(AdminUser::query()->firstOrFail(), 'admin');

        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('المحاولة 1')->assertSee($captain->captain->full_name);
        $this->get(route('admin.captains.index', ['presence' => 'on_trip']))->assertOk()->assertSee($captain->captain->full_name);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    /**
     * @return list<int>
     */
    private function recipients(Order $order): array
    {
        return $this->attempt($order)->recipients()->orderBy('id')->pluck('captain_user_id')->all();
    }
}
