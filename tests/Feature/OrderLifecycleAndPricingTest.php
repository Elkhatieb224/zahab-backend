<?php

namespace Tests\Feature;

use App\Domain\Orders\OrderStatus as DomainOrderStatus;
use App\Domain\Orders\ServiceType as DomainServiceType;
use App\Enums\OrderStatus;
use App\Models\AdminUser;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Services\Orders\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\Pricing\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderLifecycleAndPricingTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
    }

    public function test_scenarios_5_to_10_order_lifecycle_purchase_delivery_split_and_payment(): void
    {
        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966511110001',
            'password_hash' => bcrypt('pass12345'),
            'status' => 'active',
        ]);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل الطلبات']);

        $captainUser = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966511110002',
            'password_hash' => bcrypt('pass12345'),
            'status' => 'active',
        ]);
        $captain = Captain::query()->create([
            'user_id' => $captainUser->id,
            'full_name' => 'سائق مستقل',
            'driver_type' => Captain::TYPE_INDEPENDENT,
            'vehicle_class' => 'bike',
            'kyc_status' => 'approved',
        ]);

        // Scenario 5: Create Order
        $orders = app(OrderService::class);
        $order = $orders->create($customerUser->id, DomainServiceType::StoreOrder, [
            'pickup_address' => 'متجر زهاب المركزي',
            'delivery_address' => 'حي الملقا، الرياض',
            'delivery_lat' => 24.80,
            'delivery_lng' => 46.61,
            'notes' => 'أغراض منزلية',
        ], 'طلب مقاضي');
        $this->assertSame(OrderStatus::WaitingOffers->value, $order->status);

        // Scenario 6: Assign Driver
        $orders->reassign($order, $captain, $this->super->id, 'إسناد تشغيلي مباشر');
        $this->assertSame($captainUser->id, $order->fresh()->assignment->captain_user_id);

        // Scenario 8 & 9: Purchases (150) stay separate from delivery (20). VAT is 15% of delivery (3). Discount (5).
        $orders->reconcilePurchases($order->fresh(), 150.00, 20.00, 5.00, 3.00, $this->super->id);
        $order->refresh();

        $this->assertSame('150.00', number_format((float) $order->purchases_amount_sar, 2, '.', ''));
        $this->assertSame('20.00', number_format((float) $order->delivery_fee_sar, 2, '.', ''));
        $this->assertSame('5.00', number_format((float) $order->discount_sar, 2, '.', ''));
        $this->assertSame('168.00', $order->computeExpectedTotalSar());

        // Scenario 10: Record Electronic Payment (168 SAR)
        $order->update(['status' => OrderStatus::OfferSelected->value]);
        $payment = app(PaymentService::class)->stubCapture($customerUser, $order->fresh(), 'mada');
        $this->assertSame('captured', $payment->status);
        $this->assertSame('168.00', number_format((float) $payment->amount_sar, 2, '.', ''));
        $this->assertSame('matched', $order->fresh()->reconciliation_status);

        // Purchases (150) recorded as purchases_pass_through, NOT platform revenue!
        $summary = app(LedgerService::class)->platformSummary();
        $this->assertSame('150.00', $summary['purchases_pass_through']);
        $this->assertSame('168.00', $summary['electronic_payments']);

        // Scenario 7: Complete Order & Verify Status History
        $orders->transition($order->fresh(), DomainOrderStatus::Delivered, $this->super->id, 'تم التسليم والتحقق', force: true);
        $this->assertSame(OrderStatus::Delivered->value, $order->fresh()->status);
        $this->assertGreaterThanOrEqual(2, $order->statusHistories()->count());
    }

    public function test_scenario_20_pricing_change_never_alters_historical_orders(): void
    {
        $pricing = app(PricingService::class);
        $rule = $pricing->createRule([
            'name_ar' => 'تسعير الرياض',
            'price_per_km_sar' => 2.00,
            'min_delivery_fee_sar' => 15.00,
            'service_fee_sar' => 2.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 15.00,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ], $this->super->id, 'الإصدار الأول');

        $customerUser = User::query()->create([
            'actor_type' => 'customer',
            'phone' => '+966511110099',
            'password_hash' => bcrypt('pass12345'),
            'status' => 'active',
        ]);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل تاريخي']);

        $feeBefore = $pricing->estimateDeliveryFee($rule, 10.0); // 10km * 2 + 2 = 22.00
        $historicalOrder = Order::query()->create([
            'customer_user_id' => $customerUser->id,
            'service_type' => 'deliverItem',
            'title' => 'طلب تاريخي',
            'status' => OrderStatus::Delivered->value,
            'delivery_fee_sar' => $feeBefore,
            'price_sar' => $feeBefore,
            'pricing_snapshot_json' => $pricing->snapshot($rule),
        ]);

        // Now double the pricing rule!
        $pricing->updateRule($rule, [
            'price_per_km_sar' => 5.00,
            'min_delivery_fee_sar' => 30.00,
            'service_fee_sar' => 5.00,
            'platform_commission_type' => 'percent',
            'platform_commission_value' => 25.00,
        ], $this->super->id, 'رفع الأسعار الموسمية');

        // Rule version bumped & history preserved
        $this->assertSame(2, $rule->fresh()->version);
        $this->assertSame(2, $rule->histories()->count());

        // Historical order MUST remain completely unchanged at 22.00 SAR & v1 snapshot!
        $historicalOrder->refresh();
        $this->assertSame('22.00', number_format((float) $historicalOrder->delivery_fee_sar, 2, '.', ''));
        $this->assertSame(1, $historicalOrder->pricing_snapshot_json['version']);
        $this->assertSame('2.00', (string) $historicalOrder->pricing_snapshot_json['price_per_km_sar']);
    }
}
