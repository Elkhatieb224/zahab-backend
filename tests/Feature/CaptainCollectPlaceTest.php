<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\RunsTrips;
use Tests\TestCase;

class CaptainCollectPlaceTest extends TestCase
{
    use RefreshDatabase;
    use RunsTrips;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_the_captain_marks_each_place_before_starting_delivery(): void
    {
        $customer = $this->customer();
        $captain = $this->captain(1, [
            'last_lat' => 29.078,
            'last_lng' => 31.098,
        ]);
        $id = $this->as($customer)->postJson('/api/v1/customer/orders', [
            'service_type' => 'storeOrder',
            'delivery_address' => 'البيت',
            'delivery_lat' => 29.07,
            'delivery_lng' => 31.09,
            'payload' => [
                'categories' => ['cafe', 'pharmacy'],
                'notes' => ['cafe' => 'قهوة', 'pharmacy' => 'دواء'],
                'places' => [
                    ['category' => 'cafe', 'address' => 'الكافيه', 'lat' => 29.078, 'lng' => 31.098],
                    ['category' => 'pharmacy', 'address' => 'الصيدلية', 'lat' => 29.074, 'lng' => 31.094],
                ],
            ],
        ])->assertCreated()->json('data.id');

        $order = Order::query()->where('public_id', $id)->firstOrFail();
        $this->accept($customer, $order, $this->offer($captain, $order)->assertCreated()->json('data.id'))->assertOk();

        $this->as($captain)->postJson("/api/v1/captain/orders/{$id}/picked-up")
            ->assertStatus(422)
            ->assertJsonPath('error.message', 'استلم من كل الأماكن أولاً');

        $this->as($captain)->postJson("/api/v1/captain/orders/{$id}/collect-place", ['category' => 'cafe'])
            ->assertOk()
            ->assertJsonPath('data.payload.collected_places.0', 'cafe');

        $this->as($captain)->postJson("/api/v1/captain/orders/{$id}/picked-up")
            ->assertStatus(422);

        $this->as($captain)->postJson("/api/v1/captain/orders/{$id}/collect-place", ['category' => 'pharmacy'])
            ->assertOk();

        $this->as($captain)->postJson("/api/v1/captain/orders/{$id}/picked-up")
            ->assertOk()
            ->assertJsonPath('data.status', 'pickedUp');
    }
}
