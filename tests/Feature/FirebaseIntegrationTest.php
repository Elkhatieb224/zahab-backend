<?php

namespace Tests\Feature;

use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\ServiceType;
use App\Jobs\PublishOrderRealtimeJob;
use App\Jobs\SendPushJob;
use App\Models\AdminUser;
use App\Models\AppNotification;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\DeviceToken;
use App\Models\NotificationCampaign;
use App\Models\NotificationDelivery;
use App\Models\NotificationTemplate;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderRealtimeState;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Notifications\CampaignService;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FirebaseIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private const PLACES = [
        'pickup_address' => 'الملقا', 'pickup_lat' => 24.71, 'pickup_lng' => 46.67,
        'delivery_address' => 'العليا', 'delivery_lat' => 24.75, 'delivery_lng' => 46.70,
    ];

    private const DB_URL = 'https://demo-rtdb.europe-west1.firebasedatabase.app';

    /** @var list<string> */
    private array $tempFiles = [];

    private string $publicKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function test_nothing_is_sent_while_firebase_is_not_configured(): void
    {
        Http::fake();
        [$customer, , $publicId] = $this->assignedOrder();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", ['body' => 'مرحبا'])->assertCreated();
        $this->postJson('/api/v1/firebase/token')
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'realtime_unavailable');

        Http::assertNothingSent();
    }

    public function test_custom_token_is_signed_for_the_signed_in_user_only(): void
    {
        $this->configureFirebase();
        $customer = $this->customer('+966500001111');

        $this->postJson('/api/v1/firebase/token')->assertUnauthorized();

        Sanctum::actingAs($customer);
        $token = $this->postJson('/api/v1/firebase/token')->assertOk()->json('data.token');

        [$header, $claims, $signature] = explode('.', $token);
        $this->assertSame(1, openssl_verify("{$header}.{$claims}", $this->decode($signature), $this->publicKey, OPENSSL_ALGO_SHA256));

        $payload = json_decode($this->decode($claims), true);
        $this->assertSame($customer->public_id, $payload['uid']);
        $this->assertSame('customer', $payload['claims']['actor_type']);
        $this->assertLessThanOrEqual(3600, $payload['exp'] - $payload['iat']);
    }

    public function test_message_publishes_a_signal_without_the_text_and_pushes_to_the_other_party(): void
    {
        [$customer, $captain, $publicId] = $this->assignedOrder();
        $this->device($customer, 'customer-device');
        $this->device($captain, 'captain-device');
        $this->configureFirebase();

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", ['body' => 'نص سري'])->assertCreated();

        $publish = $this->publishes()->last();
        $this->assertEquals(
            [$customer->public_id => true, $captain->public_id => true],
            $publish["order_members/{$publicId}"],
        );
        $this->assertIsInt($publish["orders/{$publicId}/chat"]['last_message_id']);

        $pushes = $this->pushes();
        $this->assertSame(['captain-device'], $pushes->pluck('message.token')->all());
        $this->assertSame('chat', $pushes[0]['message']['data']['category']);
        $this->assertSame($publicId, $pushes[0]['message']['data']['order_id']);

        Http::assertNotSent(fn (Request $request) => str_contains(
            json_encode($request->data(), JSON_UNESCAPED_UNICODE),
            'نص سري',
        ));
    }

    public function test_location_updates_never_reach_firebase(): void
    {
        [, $captain, $publicId] = $this->assignedOrder();
        $this->configureFirebase();

        Sanctum::actingAs($captain);
        foreach ([24.81, 24.82, 24.83] as $lat) {
            $this->postJson("/api/v1/captain/orders/{$publicId}/location", ['lat' => $lat, 'lng' => 46.61])->assertOk();
        }
        $this->assertCount(0, $this->publishes());

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        app(OrderService::class)->cancel($order, 'system', 'test', null, true);

        $this->assertSame(OrderStatus::Cancelled->value, $this->publishes()->last()["orders/{$publicId}/state"]['status']);
        $this->assertStringNotContainsString('24.8', json_encode($this->publishes()));
    }

    public function test_only_the_changed_part_is_published(): void
    {
        [$customer, $captain, $publicId] = $this->assignedOrder();
        $this->configureFirebase();
        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", ['body' => 'أولى'])->assertCreated();

        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", ['body' => 'ثانية'])->assertCreated();
        $this->assertSame(["orders/{$publicId}/chat"], array_keys($this->publishes()->last()));

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$publicId}/picked-up")->assertOk();
        $this->assertSame(["orders/{$publicId}/state"], array_keys($this->publishes()->last()));
        $this->assertSame('pickedUp', $this->publishes()->last()["orders/{$publicId}/state"]['status']);
    }

    public function test_a_status_missed_during_an_outage_is_delivered_later_and_only_once(): void
    {
        [, $captain, $publicId] = $this->assignedOrder();
        $this->configureFirebase();
        $isDown = true;
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
            self::DB_URL.'/*' => function () use (&$isDown) {
                return $isDown ? Http::response([], 503) : Http::response(null, 204);
            },
        ]);

        Sanctum::actingAs($captain);
        $this->postJson("/api/v1/captain/orders/{$publicId}/picked-up")->assertOk();
        $row = OrderRealtimeState::query()->sole();
        $this->assertGreaterThan($row->published_version, $row->version);
        $this->assertNotNull($row->last_error);

        $isDown = false;
        $this->travel(2)->minutes();
        $this->artisan('zahab:publish-pending')->assertSuccessful();
        $sent = $this->publishes()->count();
        $this->assertSame('pickedUp', $this->publishes()->last()["orders/{$publicId}/state"]['status']);

        // A repeated or late job finds nothing newer to send.
        PublishOrderRealtimeJob::dispatchSync($row->order_id);
        $this->artisan('zahab:publish-pending')->assertSuccessful();
        $this->assertCount($sent, $this->publishes());
        $this->assertNull($row->refresh()->last_error);
    }

    public function test_firebase_work_waits_in_the_queue_and_not_in_the_request(): void
    {
        [$customer, , $publicId] = $this->assignedOrder();
        $this->configureFirebase();
        config(['queue.default' => 'database']);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", ['body' => 'مرحبا'])->assertCreated();

        $this->assertCount(0, $this->publishes());
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_new_order_push_is_skipped_after_the_search_ends(): void
    {
        $captain = $this->captain('+966500002222');
        $this->device($captain, 'captain-device');
        $this->configureFirebase();
        config(['queue.default' => 'database']);
        Sanctum::actingAs($this->customer('+966500001111'));
        $publicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value, ...self::PLACES,
        ])->assertCreated()->json('data.id');
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
        $delivery = NotificationDelivery::query()->where('user_id', $captain->id)->sole();
        $this->postJson("/api/v1/customer/orders/{$publicId}/cancel")->assertOk();

        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame('skipped', $delivery->refresh()->status);
        $this->assertCount(0, $this->pushes());
    }

    public function test_reassigned_captain_loses_access(): void
    {
        [$customer, $captain, $publicId] = $this->assignedOrder();
        $replacement = $this->captain('+966500003333');
        $this->configureFirebase();

        $order = Order::query()->where('public_id', $publicId)->firstOrFail();
        app(OrderService::class)->reassign($order, $replacement->captain, AdminUser::query()->value('id'), 'test');

        $members = $this->publishes()->last()["order_members/{$publicId}"];
        $this->assertArrayHasKey($customer->public_id, $members);
        $this->assertArrayHasKey($replacement->public_id, $members);
        $this->assertArrayNotHasKey($captain->public_id, $members);
    }

    public function test_saved_notifications_are_pushed_and_dead_tokens_are_removed(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->device($customer, 'dead-device');
        $this->configureFirebase();

        $this->notification($customer);

        $this->assertCount(2, $this->pushes());
        $this->assertSame(['live-device'], $customer->deviceTokens()->pluck('token')->all());
    }

    public function test_firebase_outage_does_not_break_chat(): void
    {
        [$customer, $captain, $publicId] = $this->assignedOrder();
        $this->device($captain, 'captain-device');
        $this->configureFirebase(outage: true);

        Sanctum::actingAs($customer);
        $this->postJson("/api/v1/customer/orders/{$publicId}/messages", ['body' => 'مرحبا'])->assertCreated();
        $this->assertSame(1, $captain->deviceTokens()->count());
    }

    public function test_device_moves_to_the_last_signed_in_user_and_can_be_removed(): void
    {
        $first = $this->customer('+966500001111');
        $second = $this->customer('+966500004444');
        $payload = ['token' => 'shared-device', 'platform' => 'android'];

        Sanctum::actingAs($first);
        $this->postJson('/api/v1/devices', $payload)->assertOk();
        Sanctum::actingAs($second);
        $this->postJson('/api/v1/devices', $payload)->assertOk();

        $this->assertSame(0, $first->deviceTokens()->count());
        $this->assertSame(1, $second->deviceTokens()->count());

        Sanctum::actingAs($first);
        $this->postJson('/api/v1/devices/unregister', ['token' => 'shared-device'])->assertOk();
        $this->assertSame(1, $second->deviceTokens()->count());

        Sanctum::actingAs($second);
        $this->postJson('/api/v1/devices/unregister', ['token' => 'shared-device'])->assertOk();
        $this->assertSame(0, $second->deviceTokens()->count());
    }

    public function test_push_results_are_recorded_and_unusable_tokens_are_removed(): void
    {
        $customer = $this->customer('+966500001111');
        foreach (['live-device', 'dead-device', 'malformed-device'] as $token) {
            $this->device($customer, $token);
        }
        $this->configureFirebase();

        $notification = $this->notification($customer);

        $this->assertSame(['live-device'], $customer->deviceTokens()->pluck('token')->all());
        $this->assertSame(
            ['sent', 'invalid_token', 'invalid_token'],
            NotificationDelivery::query()->where('notification_id', $notification->id)->orderBy('id')->pluck('status')->all(),
        );
        $message = $this->pushes()->first()['message'];
        $this->assertSame("n{$notification->id}", $message['data']['push_id']);
        $this->assertSame("n{$notification->id}", $message['android']['notification']['tag']);
        $this->assertSame("n{$notification->id}", $message['apns']['headers']['apns-collapse-id']);
    }

    public function test_failed_push_is_retried_then_marked_failed(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->configureFirebase(outage: true);

        $this->notification($customer);

        $delivery = NotificationDelivery::query()->where('channel', 'push')->sole();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame(3, $delivery->attempts);
        $this->assertCount(3, $this->pushes());
        $this->assertSame(1, $customer->deviceTokens()->count());
    }

    public function test_a_handled_push_is_not_sent_again(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->configureFirebase();
        $this->notification($customer);

        SendPushJob::dispatchSync(NotificationDelivery::query()->sole()->id, 'عنوان', 'نص', []);

        $this->assertCount(1, $this->pushes());
    }

    public function test_push_choices_are_saved_and_respected_without_hiding_the_inbox(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->configureFirebase();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/me/notification-settings')
            ->assertOk()
            ->assertJsonPath('data', ['offers' => true, 'orderStatus' => true, 'promotions' => true]);
        $this->patchJson('/api/v1/me/notification-settings', ['key' => 'orderStatus', 'enabled' => false])
            ->assertOk()
            ->assertJsonPath('data.orderStatus', false);
        $this->patchJson('/api/v1/me/notification-settings', ['key' => 'unknown', 'enabled' => false])->assertStatus(422);

        $this->notification($customer);
        $this->assertCount(0, $this->pushes());
        $this->getJson('/api/v1/customer/notifications')->assertOk()->assertJsonCount(1, 'data');

        $this->notification($customer, 'offers');
        $this->assertCount(1, $this->pushes());
    }

    public function test_suspended_account_loses_live_access_and_pushes(): void
    {
        [$customer, $captain, $publicId] = $this->assignedOrder();
        $this->device($customer, 'live-device');
        $this->configureFirebase();

        $customer->update(['status' => 'suspended']);

        $this->assertSame([$captain->public_id => true], $this->publishes()->last()["order_members/{$publicId}"]);
        $this->notification($customer);
        $this->assertCount(0, $this->pushes());
    }

    public function test_changing_the_password_signs_other_devices_out_of_push(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'other-device');
        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/me/password', [
            'current_password' => 'password12345',
            'password' => 'new-password12345',
        ])->assertOk();

        $this->assertSame(0, $customer->deviceTokens()->count());
    }

    public function test_admin_campaign_reaches_only_the_selected_users(): void
    {
        $selected = $this->customer('+966500001111');
        $other = $this->customer('+966500004444');
        $this->device($selected, 'selected-device');
        $this->device($other, 'other-device');
        $this->configureFirebase();
        $admin = AdminUser::query()->firstOrFail();
        $form = ['title_ar' => 'عرض', 'body_ar' => 'نص العرض', 'audience_type' => 'specific_customers'];

        $this->actingAs($admin, 'admin')
            ->post(route('admin.notifications.campaigns.send'), $form)
            ->assertSessionHasErrors('user_ids');
        $this->actingAs($admin, 'admin')
            ->post(route('admin.notifications.campaigns.send'), $form + ['user_ids' => [$selected->id]])
            ->assertSessionHasNoErrors();

        $campaign = NotificationCampaign::query()->sole();
        $this->assertSame(['sent', 1, 1, 0], [$campaign->status, $campaign->total_recipients, $campaign->sent_count, $campaign->failed_count]);
        $this->assertSame(['selected-device'], $this->pushes()->pluck('message.token')->all());
        $this->actingAs($admin, 'admin')->get(route('admin.notifications.index'))->assertOk()->assertSee('user_ids[]', false);
    }

    public function test_template_channel_decides_between_inbox_and_push(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->configureFirebase();
        $send = function (string $channel) use ($customer): void {
            $template = NotificationTemplate::query()->create([
                'code' => $channel, 'name_ar' => $channel, 'title_ar' => 'ع', 'body_ar' => 'ن', 'channel' => $channel,
            ]);
            app(CampaignService::class)->createAndDispatch([
                'title_ar' => $channel, 'body_ar' => 'نص', 'template_id' => $template->id,
                'audience_type' => 'specific_customers', 'filters_json' => ['user_ids' => [$customer->id]],
            ], AdminUser::query()->value('id'));
        };

        $send('in_app');
        $this->assertCount(0, $this->pushes());
        $send('push');
        $this->assertCount(1, $this->pushes());

        Sanctum::actingAs($customer);
        $titles = $this->getJson('/api/v1/customer/notifications')->assertOk()->json('data.*.title');
        $this->assertSame(['in_app'], $titles);
    }

    public function test_scheduled_campaign_is_sent_once_when_due(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->configureFirebase();
        app(CampaignService::class)->createAndDispatch([
            'title_ar' => 'مجدول', 'body_ar' => 'نص', 'audience_type' => 'all_customers',
            'scheduled_at' => now()->addHour(),
        ], AdminUser::query()->value('id'));

        $this->artisan('zahab:send-scheduled-campaigns')->assertSuccessful();
        $this->assertCount(0, $this->pushes());

        $this->travel(61)->minutes();
        $this->artisan('zahab:send-scheduled-campaigns')->assertSuccessful();
        $this->artisan('zahab:send-scheduled-campaigns')->assertSuccessful();

        $this->assertSame('sent', NotificationCampaign::query()->sole()->status);
        $this->assertSame(['live-device'], $this->pushes()->pluck('message.token')->all());
    }

    public function test_retrying_a_campaign_sends_its_failed_pushes_again(): void
    {
        $customer = $this->customer('+966500001111');
        $this->device($customer, 'live-device');
        $this->configureFirebase();
        $service = app(CampaignService::class);
        $adminId = (int) AdminUser::query()->value('id');
        $campaign = $service->createAndDispatch([
            'title_ar' => 'عرض', 'body_ar' => 'نص', 'audience_type' => 'all_customers',
        ], $adminId);
        NotificationDelivery::query()->where('channel', 'push')->update(['status' => 'failed']);

        $this->assertSame(1, $service->retryFailed($campaign, $adminId));

        $this->assertCount(2, $this->pushes());
        $this->assertSame('sent', NotificationDelivery::query()->where('channel', 'push')->sole()->status);
        $this->assertSame(1, AppNotification::query()->where('user_id', $customer->id)->count());
    }

    private function configureFirebase(bool $outage = false): void
    {
        // Windows PHP builds often ship without a default openssl.cnf.
        $cnf = $this->tempFile("[req]\ndistinguished_name = dn\n[dn]\n");
        $options = ['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $key = openssl_pkey_new($options);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $privateKey, null, $options);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        config([
            'firebase.project_id' => 'demo',
            'firebase.database_url' => self::DB_URL,
            'firebase.credentials' => $this->tempFile(json_encode([
                'project_id' => 'demo',
                'client_email' => 'server@demo.iam.gserviceaccount.com',
                'private_key' => $privateKey,
            ])),
        ]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
            self::DB_URL.'/*' => $outage ? Http::response([], 500) : Http::response(null, 204),
            'fcm.googleapis.com/*' => function (Request $request) use ($outage) {
                if ($outage) {
                    return Http::response([], 503);
                }
                if ($request['message']['token'] === 'malformed-device') {
                    return Http::response(['error' => ['details' => [
                        ['errorCode' => 'INVALID_ARGUMENT'],
                        ['fieldViolations' => [['field' => 'message.token']]],
                    ]]], 400);
                }
                if ($request['message']['token'] === 'dead-device') {
                    return Http::response(['error' => ['details' => [['errorCode' => 'UNREGISTERED']]]], 404);
                }

                return Http::response(['name' => 'ok']);
            },
        ]);
    }

    private function publishes(): Collection
    {
        return Http::recorded(fn (Request $request) => str_starts_with($request->url(), self::DB_URL))
            ->map(fn (array $pair) => $pair[0]->data())
            ->values();
    }

    private function pushes(): Collection
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'fcm.googleapis.com'))
            ->map(fn (array $pair) => json_decode($pair[0]->body(), true))
            ->values();
    }

    /**
     * @return array{0: User, 1: User, 2: string}
     */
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

    private function notification(User $user, string $category = 'orders', string $channel = 'both'): AppNotification
    {
        return AppNotification::query()->create([
            'user_id' => $user->id,
            'title' => 'عنوان',
            'body' => 'نص',
            'channel' => $channel,
            'category' => $category,
            'data_json' => ['order_id' => 'abc', 'nested' => ['ignored' => true]],
            'created_at' => now(),
        ]);
    }

    private function device(User $user, string $token): void
    {
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'token' => $token,
            'token_hash' => DeviceToken::hashFor($token),
            'platform' => 'android',
        ]);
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

    private function tempFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zahab');
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function decode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'));
    }
}
