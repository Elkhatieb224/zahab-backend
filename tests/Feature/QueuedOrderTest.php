<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AdminUser;
use App\Models\AppNotification;
use App\Models\Assignment;
use App\Models\Captain;
use App\Models\Offer;
use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class QueuedOrderTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    private User $captain;

    private User $first;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Captain::query()->update(['presence' => 'offline']);
        $this->captain = $this->captain(1);
        $this->first = $this->customer();
        $this->second = $this->customer();
    }

    public function test_a_captain_cannot_bid_before_the_on_the_way_stage(): void
    {
        $active = $this->assigned($this->first, $this->captain);
        $other = $this->createOrder($this->second);

        $this->offer($this->captain, $other)->assertStatus(422);
        $this->as($this->captain)->postJson("/api/v1/captain/orders/{$active->public_id}/picked-up")->assertOk();
        $this->offer($this->captain, $other)->assertStatus(422);
        $this->assertSame(0, $this->attempt($other)->recipients()->count());

        $this->as($this->captain)->postJson("/api/v1/captain/orders/{$active->public_id}/on-the-way")->assertOk();
        $this->as($this->captain)->getJson('/api/v1/captain/state')
            ->assertJsonPath('data.on_trip', true)
            ->assertJsonPath('data.availability', 'accepting_next');
        $this->offer($this->captain, $other)->assertCreated();
    }

    public function test_the_accepted_extra_order_waits_then_starts_by_itself(): void
    {
        [$active, $queued] = $this->activeAndQueued();

        $this->assertSame('queued', $queued->assignment->status);
        $this->assertSame('35.00', (string) $queued->price_sar);
        $this->as($this->captain)->getJson('/api/v1/captain/state')
            ->assertJsonPath('data.current_order.id', $active->public_id)
            ->assertJsonPath('data.queued_order.id', $queued->public_id)
            ->assertJsonPath('data.queued_order.customer.phone', null)
            ->assertJsonPath('data.can_receive_orders', false);
        $this->postJson("/api/v1/captain/orders/{$queued->public_id}/picked-up")->assertStatus(422);
        $this->postJson("/api/v1/captain/orders/{$queued->public_id}/location", ['lat' => 24.7, 'lng' => 46.6])->assertStatus(422);

        $this->deliver($this->first, $this->captain, $active)->assertOk();

        $this->assertSame(['completed', 'active'], [$active->assignment->refresh()->status, $queued->assignment->refresh()->status]);
        $this->assertNotNull($queued->assignment->activated_at);
        $this->as($this->captain)->getJson('/api/v1/captain/orders/current')
            ->assertJsonPath('data.id', $queued->public_id)
            ->assertJsonPath('data.price_sar', '35.00')
            ->assertJsonPath('data.customer.phone', $this->second->phone);
        foreach ([$this->captain, $this->second] as $user) {
            $this->assertTrue(AppNotification::query()->where('user_id', $user->id)->where('title', 'like', 'بدأ%')->exists());
        }
        $this->postJson("/api/v1/captain/orders/{$queued->public_id}/picked-up")->assertOk();
    }

    public function test_a_second_queued_order_is_impossible(): void
    {
        $this->assigned($this->first, $this->captain, 'onTheWay');
        [$a, $b] = [$this->createOrder($this->second), $this->createOrder($this->customer())];
        $offerA = $this->offer($this->captain, $a)->json('data.id');
        $offerB = $this->offer($this->captain, $b)->json('data.id');

        $this->accept($this->second, $a, $offerA)->assertOk();
        $this->assertSame(['withdrawn', 'captain_busy'], array_values(Offer::query()->find($offerB)->only(['status', 'closed_reason'])));
        $this->accept($b->customer, $b, $offerB)->assertStatus(422);
        $this->offer($this->captain, $b)->assertStatus(422);

        // The database refuses it even if the checks above were skipped.
        $this->expectException(UniqueConstraintViolationException::class);
        Assignment::query()->create([
            'order_id' => $b->id, 'offer_id' => $offerB, 'captain_user_id' => $this->captain->id,
            'status' => 'queued', 'slot_key' => "queued:{$this->captain->id}", 'assigned_at' => now(),
        ]);
    }

    public function test_customer_cancels_the_queued_order_without_touching_the_active_one(): void
    {
        [$active, $queued] = $this->activeAndQueued();

        $this->as($this->second)->postJson("/api/v1/customer/orders/{$queued->public_id}/cancel")->assertOk();

        $this->assertSame('onTheWay', $active->refresh()->status);
        $this->assertSame('active', $active->assignment->status);
        $this->assertTrue(AppNotification::query()->where('user_id', $this->captain->id)->where('title', 'أُلغي طلبك القادم')->exists());
        $this->offer($this->captain, $this->createOrder($this->customer()))->assertCreated();
    }

    public function test_captain_drops_the_queued_order_with_a_reason_and_the_customer_can_resend(): void
    {
        [$active, $queued] = $this->activeAndQueued();
        $url = "/api/v1/captain/orders/{$queued->public_id}/cancel-queued";

        $this->as($this->captain)->postJson($url, [])->assertStatus(422);
        $this->postJson("/api/v1/captain/orders/{$active->public_id}/cancel-queued", ['reason' => 'too_far'])->assertStatus(422);
        $this->as($this->captain(1))->postJson($url, ['reason' => 'too_far'])->assertForbidden();
        $this->as($this->captain)->postJson($url, ['reason' => 'too_far', 'note' => 'الطريق مغلق'])->assertOk();

        $queued->refresh();
        $this->assertSame(
            ['cancelled', 'too_far', 'الطريق مغلق', 'captain', $this->captain->id],
            [$queued->status, $queued->cancel_reason, $queued->cancel_note, $queued->cancelled_by_actor, $queued->cancelled_by_user_id],
        );
        $this->assertSame('onTheWay', $active->refresh()->status);
        $this->assertTrue(AppNotification::query()->where('user_id', $this->second->id)->where('body', 'like', 'اعتذر السائق%')->exists());
        $this->actingAs(AdminUser::query()->firstOrFail(), 'admin')->get(route('admin.orders.show', $queued))
            ->assertOk()->assertSee('المسافة بعيدة')->assertSee('الطريق مغلق')->assertSee($this->captain->captain->full_name);

        $this->as($this->second)->postJson("/api/v1/customer/orders/{$queued->public_id}/resend")->assertOk()
            ->assertJsonPath('data.status', 'waitingOffers')
            ->assertJsonPath('data.captain', null);
        // The captain who dropped it is an ordinary bidder again, with no access to the chat.
        $this->as($this->captain)->getJson("/api/v1/captain/orders/{$queued->public_id}/messages")->assertForbidden();
        $this->accept($this->second, $queued, $this->offer($this->captain, $queued)->assertCreated()->json('data.id'))->assertOk();
        $this->assertSame('queued', $queued->assignment()->sole()->status);
    }

    public function test_admin_cancelling_the_active_order_starts_the_queued_one(): void
    {
        [$active, $queued] = $this->activeAndQueued();

        app(OrderService::class)->cancel($active, 'admin', str_repeat('س', 120), AdminUser::query()->value('id'), true);

        $this->assertSame('active', $queued->assignment->refresh()->status);
        $this->assertSame(64, mb_strlen($active->refresh()->cancel_reason));
        $this->assertSame(120, mb_strlen($active->cancel_note));
    }

    public function test_reassigning_the_active_order_starts_the_queued_one_and_respects_slots(): void
    {
        [$active, $queued] = $this->activeAndQueued();
        $busy = $this->captain(1);
        $this->assigned($this->customer(), $busy, 'onTheWay');
        $orders = app(OrderService::class);

        try {
            $orders->reassign($active, $busy->captain, AdminUser::query()->value('id'), 'اختبار');
            $this->fail('A started order must not be queued behind another one.');
        } catch (InvalidArgumentException) {
            $this->assertSame($this->captain->id, $active->assignment()->sole()->captain_user_id);
        }

        $free = $this->captain(1);
        $orders->reassign($active, $free->captain, AdminUser::query()->value('id'), 'اختبار');
        $this->assertSame([$free->id, 'active'], array_values($active->assignment()->sole()->only(['captain_user_id', 'status'])));
        $this->assertSame('active', $queued->assignment->refresh()->status);
    }

    public function test_forcing_an_order_back_to_waiting_frees_the_captain(): void
    {
        $order = $this->assigned($this->first, $this->captain);

        app(OrderService::class)->transition($order, OrderStatus::WaitingOffers, AdminUser::query()->value('id'), 'تصحيح', true);

        $this->assertSame(2, $this->attempt($order)->attempt_no);
        $this->as($this->captain)->getJson('/api/v1/captain/state')->assertJsonPath('data.availability', 'available');
        $this->offer($this->captain, $order)->assertCreated();
    }

    /**
     * @return array{0: Order, 1: Order}
     */
    private function activeAndQueued(): array
    {
        $active = $this->assigned($this->first, $this->captain, 'onTheWay');
        $queued = $this->createOrder($this->second);
        $this->accept($this->second, $queued, $this->offer($this->captain, $queued, 35)->assertCreated()->json('data.id'))
            ->assertOk()->assertJsonPath('data.assignment_status', 'queued');

        return [$active, $queued->refresh()];
    }
}
