<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DriverDeduction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class CaptainOfferFollowUpTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_a_sent_offer_can_be_opened_and_its_status_follows_the_customer(): void
    {
        $captain = $this->captain();
        $customer = $this->customer();
        $order = $this->createOrder($customer);
        $offerId = $this->offer($captain, $order)->assertCreated()->json('data.id');

        $this->as($captain)->getJson('/api/v1/captain/offers')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.can_chat', false)
            ->assertJsonPath('data.0.order.delivery_address', 'العليا')
            ->assertJsonMissingPath('data.0.order.customer');

        $this->as($captain)->getJson("/api/v1/captain/offers/{$offerId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.order.pickup_address', 'الملقا');

        $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}/messages")->assertForbidden();

        $this->accept($customer, $order, $offerId)->assertOk();

        $this->as($captain)->getJson("/api/v1/captain/offers/{$offerId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.can_chat', true)
            ->assertJsonPath('data.can_cancel', true)
            ->assertJsonPath('data.order_status', 'offerSelected');

        $this->as($captain)->getJson("/api/v1/captain/orders/{$order->public_id}/messages")->assertOk();
    }

    public function test_the_captain_can_cancel_after_acceptance_and_admin_can_deduct_from_the_cancellation(): void
    {
        $captain = $this->captain();
        $customer = $this->customer();
        $order = $this->createOrder($customer);
        $offerId = $this->offer($captain, $order)->assertCreated()->json('data.id');

        $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/cancel", [
            'reason' => 'too_far',
        ])->assertForbidden();

        $this->accept($customer, $order, $offerId)->assertOk();
        $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/cancel", [])->assertStatus(422);
        $this->as($captain)->postJson("/api/v1/captain/orders/{$order->public_id}/cancel", [
            'reason' => 'vehicle_problem',
            'note' => 'الإطار تالف',
        ])->assertOk();

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('captain', $order->cancelled_by_actor);
        $this->assertSame('vehicle_problem', $order->cancel_reason);
        $this->assertSame('الإطار تالف', $order->cancel_note);

        $admin = AdminUser::query()->firstOrFail();
        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('تفاصيل الإلغاء')
            ->assertSee('عطل في المركبة')
            ->assertSee('الإطار تالف')
            ->assertSee('توقيع خصم على السائق');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.orders.cancellation-deduction', $order), [
                'amount_sar' => 15,
                'reason' => 'إلغاء بعد القبول دون مبرر كاف',
                'category' => 'operational_violation',
            ])
            ->assertRedirect();

        $deduction = DriverDeduction::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame((int) $captain->id, (int) $deduction->captain_user_id);
        $this->assertSame('approved', $deduction->approval_status);
        $this->assertSame('posted', $deduction->posting_status);
        $this->assertSame('15.00', number_format((float) $deduction->amount_sar, 2, '.', ''));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('إلغاء بعد القبول دون مبرر كاف');
    }
}
