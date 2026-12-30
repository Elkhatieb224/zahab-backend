<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AdminUser;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\DriverSettlement;
use App\Models\EarningEntry;
use App\Models\FinancialTransaction;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Assignment;
use App\Models\PricingRule;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\Earnings\EarningService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\SettlementService;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class DriverFinancialSeparationTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
    }

    public function test_scenario_1_to_4_add_company_and_independent_drivers_approve_and_suspend(): void
    {
        $area = ServiceArea::query()->create(['code' => 'RIYADH', 'name_ar' => 'الرياض', 'is_active' => true]);

        // Scenario 1: Add Company Driver
        $this->actingAs($this->super, 'admin')
            ->post(route('admin.captains.store'), [
                'full_name' => 'أحمد سائق زهاب',
                'phone' => '+966500001001',
                'password' => 'StrongPass123!',
                'driver_type' => Captain::TYPE_COMPANY,
                'vehicle_class' => 'bike',
                'service_area_id' => $area->id,
                'plate' => 'ABC-1001',
            ])->assertRedirect();

        $companyCaptain = Captain::query()->where('full_name', 'أحمد سائق زهاب')->firstOrFail();
        $this->assertSame(Captain::TYPE_COMPANY, $companyCaptain->driver_type);

        // Scenario 2: Add Independent Driver
        $this->actingAs($this->super, 'admin')
            ->post(route('admin.captains.store'), [
                'full_name' => 'سعد السائق المستقل',
                'phone' => '+966500001002',
                'password' => 'StrongPass123!',
                'driver_type' => Captain::TYPE_INDEPENDENT,
                'vehicle_class' => 'car',
                'service_area_id' => $area->id,
                'plate' => 'XYZ-2002',
            ])->assertRedirect();

        $independentCaptain = Captain::query()->where('full_name', 'سعد السائق المستقل')->firstOrFail();
        $this->assertSame(Captain::TYPE_INDEPENDENT, $independentCaptain->driver_type);

        // Scenario 3: Approve Driver
        $this->actingAs($this->super, 'admin')
            ->post(route('admin.captains.approve', $independentCaptain))
            ->assertRedirect();

        $independentCaptain->refresh();
        $this->assertSame('approved', $independentCaptain->kyc_status);
        $this->assertNotNull($independentCaptain->approved_at);

        // Scenario 4: Suspend Driver
        $this->actingAs($this->super, 'admin')
            ->post(route('admin.captains.suspend', $independentCaptain), ['reason' => 'مخالفة تشغيلية'])
            ->assertRedirect();

        $independentCaptain->refresh();
        $this->assertSame('suspended', $independentCaptain->kyc_status);
        $this->assertSame('offline', $independentCaptain->presence);
    }

    public function test_scenario_11_and_12_independent_driver_earns_per_order_while_company_driver_never_does(): void
    {
        PricingRule::query()->update(['is_active' => false]);
        PricingRule::query()->create([
            'name_ar' => 'قاعدة افتراضية',
            'price_per_km_sar' => 2.00,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 0.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 20.00, // 20% commission on delivery fee ONLY
            'is_active' => true,
            'effective_from' => now()->subDay(),
        ]);

        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966500002000',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل تجريبي']);

        $companyUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966500002001',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        $companyDriver = Captain::query()->create([
            'user_id' => $companyUser->id,
            'full_name' => 'سائق شركة',
            'driver_type' => Captain::TYPE_COMPANY,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
        ]);

        $independentUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966500002002',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        $independentDriver = Captain::query()->create([
            'user_id' => $independentUser->id,
            'full_name' => 'سائق مستقل',
            'driver_type' => Captain::TYPE_INDEPENDENT,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
        ]);

        // Order A -> Company Driver (purchases 150 SAR, delivery fee 20 SAR)
        $orderA = Order::query()->create([
            'customer_user_id' => $customerUser->id,
            'service_type' => 'storeOrder',
            'title' => 'طلب شركة',
            'status' => OrderStatus::Delivered->value,
            'purchases_amount_sar' => 150.00,
            'delivery_fee_sar' => 20.00,
            'price_sar' => 20.00,
            'completed_at' => now(),
        ]);
        $offerA = Offer::query()->create([
            'order_id' => $orderA->id,
            'captain_user_id' => $companyUser->id,
            'price_sar' => 20.00,
            'eta_minutes' => 15,
            'courier_name_snapshot' => 'سائق',
            'status' => 'accepted',
        ]);
        Assignment::query()->create([
            'order_id' => $orderA->id,
            'offer_id' => $offerA->id,
            'captain_user_id' => $companyUser->id,
            'assigned_at' => now()->subMinutes(20),
        ]);

        // Order B -> Independent Driver (purchases 150 SAR, delivery fee 20 SAR)
        $orderB = Order::query()->create([
            'customer_user_id' => $customerUser->id,
            'service_type' => 'storeOrder',
            'title' => 'طلب مستقل',
            'status' => OrderStatus::Delivered->value,
            'purchases_amount_sar' => 150.00,
            'delivery_fee_sar' => 20.00,
            'price_sar' => 20.00,
            'completed_at' => now(),
        ]);
        $offerB = Offer::query()->create([
            'order_id' => $orderB->id,
            'captain_user_id' => $independentUser->id,
            'price_sar' => 20.00,
            'eta_minutes' => 15,
            'courier_name_snapshot' => 'سائق',
            'status' => 'accepted',
        ]);
        Assignment::query()->create([
            'order_id' => $orderB->id,
            'offer_id' => $offerB->id,
            'captain_user_id' => $independentUser->id,
            'assigned_at' => now()->subMinutes(20),
        ]);

        $earnings = app(EarningService::class);
        $entryCompany = $earnings->accrueOnDelivery($orderA->fresh());
        $entryIndependent = $earnings->accrueOnDelivery($orderB->fresh());

        // Scenario 12: Company driver MUST NOT get per-order earning or independent commission!
        $this->assertNull($entryCompany);
        $this->assertDatabaseMissing('earning_entries', [
            'captain_user_id' => $companyUser->id,
            'kind' => 'fare',
        ]);
        $this->assertDatabaseMissing('financial_transactions', [
            'captain_user_id' => $companyUser->id,
            'category' => 'independent_driver_earning',
        ]);

        // Scenario 11: Independent driver gets delivery fee (20) - 20% commission (4) = 16 SAR.
        // Purchases (150 SAR) stay outside delivery profit and platform commission.
        $this->assertNotNull($entryIndependent);
        $this->assertSame('16.00', number_format((float) $entryIndependent->net_sar, 2, '.', ''));
        $this->assertSame('fare', $entryIndependent->kind);
        $this->assertSame('4.00', number_format((float) $orderB->fresh()->platform_commission_sar, 2, '.', ''));
        $this->assertDatabaseHas('earning_entries', [
            'order_id' => $orderB->id,
            'kind' => 'purchases',
            'net_sar' => 150,
            'status' => 'collected_cash',
        ]);

        // Platform accounting summary MUST exclude 150 SAR purchases from platform revenue
        $summary = app(LedgerService::class)->platformSummary();
        $this->assertSame('4.00', $summary['platform_commissions']);
        $this->assertSame('16.00', $summary['independent_driver_dues']);
    }

    public function test_scenario_15_settlement_prevents_duplicate_orders_and_blocks_unapproved_payout(): void
    {
        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966500003000',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل']);

        $independentUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966500003001',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        $driver = Captain::query()->create([
            'user_id' => $independentUser->id,
            'full_name' => 'مستقل للتسوية',
            'driver_type' => Captain::TYPE_INDEPENDENT,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
        ]);

        $order = Order::query()->create([
            'customer_user_id' => $customerUser->id,
            'service_type' => 'deliverItem',
            'title' => 'طلب تسوية',
            'status' => OrderStatus::Delivered->value,
            'delivery_fee_sar' => 25.00,
            'price_sar' => 25.00,
            'completed_at' => now(),
        ]);
        $offer = Offer::query()->create([
            'order_id' => $order->id,
            'captain_user_id' => $independentUser->id,
            'price_sar' => 25.00,
            'eta_minutes' => 15,
            'courier_name_snapshot' => 'سائق',
            'status' => 'accepted',
        ]);
        Assignment::query()->create([
            'order_id' => $order->id,
            'offer_id' => $offer->id,
            'captain_user_id' => $independentUser->id,
            'assigned_at' => now()->subMinutes(15),
        ]);
        app(EarningService::class)->accrueOnDelivery($order);

        $settlements = app(SettlementService::class);
        $settlement = $settlements->createIndependentSettlement(
            $driver,
            now()->subDay()->toDateString(),
            now()->toDateString(),
            $this->super->id,
        );

        $this->assertSame('pending_approval', $settlement->status);
        $this->assertSame(1, $settlement->orders()->count());

        // Attempt to pay BEFORE approval MUST fail!
        try {
            $settlements->executePayout($settlement, 'TRF-EARLY', $this->super->id);
            $this->fail('Unapproved settlement payout should have been blocked.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('يجب اعتماد التسوية أولاً قبل تنفيذ الصرف', $e->getMessage());
        }

        // Attempt to settle the SAME order a second time MUST fail!
        try {
            $settlements->createIndependentSettlement(
                $driver,
                now()->subDay()->toDateString(),
                now()->toDateString(),
                $this->super->id,
            );
            $this->fail('Duplicate settlement of the same order should have been prevented.');
        } catch (InvalidArgumentException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        // Approve then execute payout -> succeeds & records payout in immutable ledger
        $settlements->approveSettlement($settlement, $this->super->id);
        $payout = $settlements->executePayout($settlement->fresh(), 'TRF-2026-999', $this->super->id);

        $this->assertSame('paid', $settlement->fresh()->status);
        $this->assertSame('TRF-2026-999', $payout->transfer_reference);
        $this->assertDatabaseHas('financial_transactions', [
            'captain_user_id' => $driver->user_id,
            'category' => 'driver_payout',
            'direction' => 'debit',
        ]);
    }
}
