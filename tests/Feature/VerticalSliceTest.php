<?php

namespace Tests\Feature;

use App\Domain\Orders\ServiceType;
use App\Models\BankAccount;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\EarningEntry;
use App\Models\KycDocument;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WalletAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VerticalSliceTest extends TestCase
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

    public function test_kyc_approval_gates_offers_and_files_stay_on_the_private_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $customer = $this->customer('+966544000001');
        $captainUser = $this->captain('+966544000002', 'draft');

        Sanctum::actingAs($captainUser);
        $this->post('/api/v1/captain/kyc', [
            'vehicle_class' => 'bike',
            'national_id' => '1098765432',
            'plate' => 'ا ب ت 1234',
            'vehicle_details' => 'هوندا 2020',
            'iban' => 'SA0380000000608010167519',
            'national_id_file' => UploadedFile::fake()->image('id.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.kyc_status', 'submitted');

        $document = KycDocument::query()->where('captain_user_id', $captainUser->id)->first();
        $this->assertNotNull($document);
        Storage::disk('local')->assertExists($document->storage_key);
        $this->assertFalse(Storage::disk('public')->exists($document->storage_key));
        $this->assertStringStartsWith('kyc/', $document->storage_key);

        $profile = $this->getJson('/api/v1/captain/kyc')->assertOk();
        $this->assertArrayNotHasKey('national_id', $profile->json('data'));
        $this->assertSame('5432', $profile->json('data.national_id_last4'));

        Sanctum::actingAs($customer);
        $orderId = $this->orderId($customer);

        Sanctum::actingAs($captainUser);
        $this->postJson("/api/v1/captain/orders/{$orderId}/offers", [
            'price_sar' => 30,
            'eta_minutes' => 10,
        ])->assertForbidden()->assertJsonPath('error.code', 'kyc_required');

        $token = $this->adminToken();
        $this->withToken($token)->postJson("/api/v1/admin/captains/{$captainUser->id}/documents/{$document->id}", [
            'decision' => 'approve',
            'note' => 'واضح',
        ])->assertOk()->assertJsonPath('data.status', 'accepted');

        $this->withToken($token)->postJson("/api/v1/admin/captains/{$captainUser->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.kyc_status', 'approved');

        $this->flushHeaders();
        $captainUser->unsetRelation('captain');
        Sanctum::actingAs($captainUser);
        $this->postJson('/api/v1/captain/presence', ['presence' => 'online', 'lat' => 24.72, 'lng' => 46.67])->assertOk();
        $this->postJson("/api/v1/captain/orders/{$orderId}/offers", [
            'price_sar' => 30,
            'eta_minutes' => 10,
        ])->assertCreated();
    }

    public function test_rejected_captain_can_resubmit_and_keep_previous_documents(): void
    {
        Storage::fake('local');
        $captainUser = $this->captain('+966544000003', 'draft');
        Sanctum::actingAs($captainUser);
        $this->kycPayload('id-a.jpg');

        $token = $this->adminToken();
        $this->withToken($token)->postJson("/api/v1/admin/captains/{$captainUser->id}/reject", [
            'reason' => 'صورة غير واضحة',
        ])->assertOk()->assertJsonPath('data.kyc_status', 'rejected');

        $this->flushHeaders();
        $captainUser->unsetRelation('captain');
        Sanctum::actingAs($captainUser);
        $this->post('/api/v1/captain/kyc/resubmit', $this->kycFields('id-b.jpg'), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.kyc_status', 'submitted');

        $this->assertSame(2, KycDocument::query()->where('captain_user_id', $captainUser->id)->count());
    }

    public function test_wallet_adjust_withdrawal_and_ticket_reply(): void
    {
        $customer = $this->customer('+966544000004');
        Sanctum::actingAs($customer);
        $this->getJson('/api/v1/customer/wallet')->assertOk()->assertJsonPath('data.balance_sar', '0.00');

        $ticketId = $this->postJson('/api/v1/support/tickets', [
            'subject' => 'تأخر الطلب',
            'body' => 'الطلب لم يتحرك',
        ])->assertCreated()->json('data.id');

        $captainUser = $this->captain('+966544000005', 'approved');
        BankAccount::query()->create([
            'captain_user_id' => $captainUser->id,
            'iban' => 'SA0380000000608010167519',
            'status' => 'pending_review',
        ]);

        Sanctum::actingAs($captainUser);
        $this->postJson('/api/v1/captain/withdrawals', ['amount_sar' => 10])
            ->assertStatus(422);

        $bank = BankAccount::query()->where('captain_user_id', $captainUser->id)->firstOrFail();
        $bank->update(['status' => 'verified', 'verified_at' => now()]);

        $this->postJson('/api/v1/captain/withdrawals', ['amount_sar' => 10])
            ->assertStatus(422);

        EarningEntry::query()->create([
            'captain_user_id' => $captainUser->id,
            'kind' => 'fare',
            'gross_sar' => 50,
            'commission_sar' => 0,
            'net_sar' => 50,
            'status' => 'available',
            'available_at' => now(),
        ]);

        $withdrawalId = $this->postJson('/api/v1/captain/withdrawals', ['amount_sar' => 20])
            ->assertCreated()
            ->assertJsonPath('data.status', 'requested')
            ->json('data.id');

        $token = $this->adminToken();
        $this->withToken($token)->postJson("/api/v1/admin/customers/{$customer->id}/wallet-adjustments", [
            'direction' => 'credit',
            'amount_sar' => '15.50',
            'reason' => 'تسوية',
        ])->assertOk()->assertJsonPath('data.balance_sar', '15.50');

        $this->withToken($token)->postJson("/api/v1/admin/withdrawals/{$withdrawalId}/decision", [
            'decision' => 'approve',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $bank->update(['status' => 'rejected']);
        $this->withToken($token)->postJson("/api/v1/admin/withdrawals/{$withdrawalId}/mark-paid", [
            'bank_reference' => 'REF-1',
        ])->assertStatus(422);

        $bank->update(['status' => 'verified']);
        $this->withToken($token)->postJson("/api/v1/admin/withdrawals/{$withdrawalId}/mark-paid", [
            'bank_reference' => 'REF-1',
        ])->assertOk()->assertJsonPath('data.status', 'paid');

        $this->withToken($token)->getJson('/api/v1/admin/tickets')
            ->assertOk()
            ->assertJsonFragment(['subject' => 'تأخر الطلب']);

        $this->withToken($token)->postJson("/api/v1/admin/tickets/{$ticketId}/messages", [
            'body' => 'نراجع الطلب الآن',
        ])->assertCreated();

        $this->assertTrue(SupportMessage::query()->where('ticket_id', $ticketId)->where('author_actor', 'admin')->exists());
        $this->assertSame('15.50', number_format((float) WalletAccount::query()->find($customer->id)->balance_sar, 2, '.', ''));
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

    private function captain(string $phone, string $kyc): User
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
            'kyc_status' => $kyc,
            'presence' => 'offline',
            'approved_at' => $kyc === 'approved' ? now() : null,
        ]);

        return $user;
    }

    private function orderId(User $customer): int
    {
        Sanctum::actingAs($customer);
        $publicId = $this->postJson('/api/v1/customer/orders', [
            'service_type' => ServiceType::DeliverItem->value,
            'title' => 'ظرف',
            ...self::PLACES,
            'payload' => ['description' => 'ظرف'],
        ])->assertCreated()->json('data.id');

        return (int) \App\Models\Order::query()->where('public_id', $publicId)->value('id');
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@zahab.local',
            'password' => 'ChangeMe_LocalOnly_123!',
        ])->assertOk()->json('data.access_token');
    }

    /**
     * @return array<string, mixed>
     */
    private function kycFields(string $filename): array
    {
        return [
            'vehicle_class' => 'bike',
            'national_id' => '1098765432',
            'plate' => 'ا ب ت 1234',
            'vehicle_details' => 'هوندا 2020',
            'iban' => 'SA0380000000608010167519',
            'national_id_file' => UploadedFile::fake()->image($filename),
        ];
    }

    private function kycPayload(string $filename): void
    {
        $this->post('/api/v1/captain/kyc', $this->kycFields($filename), ['Accept' => 'application/json'])->assertCreated();
    }
}
