<?php

namespace Tests\Feature;

use App\Domain\Orders\ServiceType;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\OrderMessage;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderChatImageTest extends TestCase
{
    use RefreshDatabase;

    private const PLACES = [
        'pickup_address' => 'الملقا', 'pickup_lat' => 24.71, 'pickup_lng' => 46.67,
        'delivery_address' => 'العليا', 'delivery_lat' => 24.75, 'delivery_lng' => 46.70,
    ];

    public function test_chat_accepts_a_gallery_photo_and_an_in_app_screenshot(): void
    {
        Storage::fake('local');
        [$customer, $captain, $publicId] = $this->assignedOrder();

        Sanctum::actingAs($customer);
        $gallery = $this->post("/api/v1/customer/orders/{$publicId}/messages", [
            'image' => UploadedFile::fake()->image('item.jpg'),
            'image_source' => 'gallery',
        ])->assertCreated()->json('data');

        $this->assertTrue($gallery['has_image']);
        $this->assertSame('gallery', $gallery['image_source']);
        $this->assertFalse($gallery['captured_in_app']);

        $shot = $this->post("/api/v1/customer/orders/{$publicId}/messages", [
            'image' => UploadedFile::fake()->image('screen.png'),
            'image_source' => 'in_app_screenshot',
        ])->assertCreated()->json('data');

        $this->assertTrue($shot['captured_in_app']);
        $this->assertSame('in_app_screenshot', $shot['image_source']);

        $listed = $this->getJson("/api/v1/customer/orders/{$publicId}/messages")
            ->assertOk()
            ->json('data');
        $this->assertSame('in_app_screenshot', $listed[1]['image_source']);

        $this->get("/api/v1/customer/orders/{$publicId}/messages/{$shot['id']}/image")
            ->assertOk();

        Sanctum::actingAs($captain);
        $this->get("/api/v1/captain/orders/{$publicId}/messages/{$shot['id']}/image")
            ->assertOk();

        $message = OrderMessage::query()->find($shot['id']);
        Storage::disk('local')->assertExists($message->image_path);
    }

    public function test_camera_capture_is_marked_as_taken_inside_the_app(): void
    {
        Storage::fake('local');
        [$customer, , $publicId] = $this->assignedOrder();

        Sanctum::actingAs($customer);
        $this->post("/api/v1/customer/orders/{$publicId}/messages", [
            'image' => UploadedFile::fake()->image('camera.jpg'),
            'image_source' => 'camera',
        ])
            ->assertCreated()
            ->assertJsonPath('data.captured_in_app', true)
            ->assertJsonPath('data.image_source', 'camera');
    }

    public function test_chat_accepts_a_voice_message(): void
    {
        Storage::fake('local');
        [$customer, $captain, $publicId] = $this->assignedOrder();

        Sanctum::actingAs($customer);
        $voice = $this->post("/api/v1/customer/orders/{$publicId}/messages", [
            'audio' => UploadedFile::fake()->create('voice.m4a', 40, 'audio/mp4'),
            'audio_duration_ms' => 2400,
        ])->assertCreated()->json('data');

        $this->assertTrue($voice['has_audio']);
        $this->assertSame(2400, $voice['audio_duration_ms']);
        $this->assertFalse($voice['has_image']);

        $this->get("/api/v1/customer/orders/{$publicId}/messages/{$voice['id']}/audio")
            ->assertOk();

        Sanctum::actingAs($captain);
        $this->get("/api/v1/captain/orders/{$publicId}/messages/{$voice['id']}/audio")
            ->assertOk();
    }

    public function test_text_messages_still_send_without_an_image(): void
    {
        [$customer, , $publicId] = $this->assignedOrder();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", [
            'body' => 'مرحبا',
        ])
            ->assertCreated()
            ->assertJsonPath('data.body', 'مرحبا')
            ->assertJsonPath('data.has_image', false)
            ->assertJsonPath('data.captured_in_app', false);
    }

    /** @return array{0: User, 1: User, 2: string} */
    private function assignedOrder(): array
    {
        $customer = $this->customer('+966500001111');
        $captain = $this->captain('+966500002222');

        Sanctum::actingAs($customer);
        $publicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            ...self::PLACES,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$publicId}/offers", [
            'price_sar' => 20,
            'eta_minutes' => 10,
        ])->assertCreated();

        Sanctum::actingAs($customer);
        $offerId = Offer::query()->latest('id')->value('id');
        $this->postJson("/api/v1/customer/orders/{$publicId}/offers/{$offerId}/accept")->assertOk();

        return [$customer, $captain, $publicId];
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
            'last_lat' => 24.72,
            'last_lng' => 46.67,
            'last_location_at' => now(),
            'approved_at' => now(),
        ]);

        return $user;
    }
}
