<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\AdminUser;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WalletAccount;
use App\Services\Disputes\DisputeService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\RefundService;
use App\Services\Rewards\RewardPenaltyService;
use App\Services\Wallets\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class RewardsRefundsDisputesTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->super = AdminUser::query()->where('email', 'admin@zahab.local')->firstOrFail();
    }

    public function test_scenarios_13_and_14_rewards_deductions_and_immutable_reversal_only(): void
    {
        $u1 = User::query()->create(['actor_type' => 'captain', 'phone' => '+966522220001', 'password_hash' => bcrypt('pass12345'), 'status' => 'active']);
        $company = Captain::query()->create(['user_id' => $u1->id, 'full_name' => 'سائق شركة 1', 'driver_type' => Captain::TYPE_COMPANY, 'vehicle_class' => 'bike', 'kyc_status' => 'approved']);

        $u2 = User::query()->create(['actor_type' => 'captain', 'phone' => '+966522220002', 'password_hash' => bcrypt('pass12345'), 'status' => 'active']);
        $independent = Captain::query()->create(['user_id' => $u2->id, 'full_name' => 'سائق مستقل 2', 'driver_type' => Captain::TYPE_INDEPENDENT, 'vehicle_class' => 'car', 'kyc_status' => 'approved']);

        $svc = app(RewardPenaltyService::class);
        $ledger = app(LedgerService::class);

        // Scenario 13: Unified reward applied to BOTH company & independent drivers
        $rewards = $svc->createRewards([
            'category' => 'performance',
            'calc_type' => 'fixed',
            'amount_sar' => 100.00,
            'reason' => 'مكافأة الأداء المتميز الشهري',
        ], [$company->user_id, $independent->user_id], $this->super->id, autoApprove: true);

        $this->assertCount(2, $rewards);
        $this->assertSame('100.00', $ledger->driverLedgerBalance($company));
        $this->assertSame('100.00', $ledger->driverLedgerBalance($independent));

        // Immutable Ledger Check: Direct update or delete MUST throw LogicException!
        $tx = FinancialTransaction::query()->findOrFail($rewards->first()->financial_transaction_id);
        try {
            $tx->update(['amount_sar' => 999.00]);
            $this->fail('Direct update of financial_transactions must be blocked.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        // Scenario 14: Deduction + Reversal Entry instead of Deletion
        $deduction = $svc->createDeductions([
            'category' => 'operational_violation',
            'calc_type' => 'fixed',
            'amount_sar' => 40.00,
            'reason' => 'تأخر متكرر غير مبرر',
        ], [$company->user_id], $this->super->id, autoApprove: true)->first();

        $this->assertSame('60.00', $ledger->driverLedgerBalance($company));

        // Reverse deduction -> balance restored to 100.00 via reversal ledger entry (original preserved!)
        $svc->reverseDeduction($deduction->fresh(), 'تم قبول اعتراض السائق', $this->super->id);
        $this->assertSame('reversed', $deduction->fresh()->posting_status);
        $this->assertSame('100.00', $ledger->driverLedgerBalance($company));
        $this->assertDatabaseCount('financial_transactions', 4); // 2 rewards + 1 deduction + 1 reversal
    }

    public function test_scenario_16_refund_to_wallet_and_over_refund_prevention(): void
    {
        $customerUser = User::query()->create(['actor_type' => 'customer', 'phone' => '+966522220010', 'password_hash' => bcrypt('pass12345'), 'status' => 'active']);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل الاسترداد']);

        $order = Order::query()->create([
            'customer_user_id' => $customerUser->id,
            'service_type' => 'storeOrder',
            'title' => 'طلب استرداد',
            'status' => OrderStatus::Delivered->value,
            'purchases_amount_sar' => 80.00,
            'delivery_fee_sar' => 20.00,
            'total_paid_sar' => 100.00,
            'payment_status' => 'captured',
        ]);
        Payment::query()->create([
            'order_id' => $order->id,
            'customer_user_id' => $customerUser->id,
            'purpose' => 'order',
            'method' => 'mada',
            'amount_sar' => 100.00,
            'status' => 'captured',
            'captured_at' => now(),
        ]);

        $refunds = app(RefundService::class);
        $refund = $refunds->request($order, 60.00, 'فارق قيمة المشتريات', 'wallet', $this->super->id);
        $refunds->approveAndProcess($refund, $this->super->id);

        $this->assertSame('processed', $refund->fresh()->status);
        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
        $wallet = WalletAccount::query()->where('customer_user_id', $customerUser->id)->firstOrFail();
        $this->assertSame('60.00', number_format((float) $wallet->balance_sar, 2, '.', ''));

        // Requesting another 50 SAR (total 110 > 100 paid) MUST fail!
        try {
            $refunds->request($order->fresh(), 50.00, 'محاولة استرداد زائدة', 'wallet', $this->super->id);
            $this->fail('Over-refunding beyond captured payment must be blocked.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exceeds captured payment', $e->getMessage());
        }
    }

    public function test_scenario_17_dispute_lifecycle_escalate_and_close_with_decision(): void
    {
        $customerUser = User::query()->create(['actor_type' => 'customer', 'phone' => '+966522220020', 'password_hash' => bcrypt('pass12345'), 'status' => 'active']);
        Customer::query()->create(['user_id' => $customerUser->id, 'full_name' => 'عميل النزاع']);

        $order = Order::query()->create([
            'customer_user_id' => $customerUser->id,
            'service_type' => 'storeOrder',
            'title' => 'طلب استرداد',
            'status' => OrderStatus::Delivered->value,
        ]);

        $disputes = app(DisputeService::class);
        $dispute = $disputes->open([
            'order_id' => $order->id,
            'complainant_type' => 'customer',
            'complainant_user_id' => $customerUser->id,
            'issue_type' => 'purchase_mismatch',
            'priority' => 'high',
            'disputed_amount_sar' => 25.00,
            'description' => 'الفاتورة الفعلية أقل بـ 25 ريال',
        ], $this->super->id);

        $this->assertTrue($order->fresh()->is_disputed);

        $disputes->escalate($dispute, 'يتطلب مراجعة مالية عاجلة', $this->super->id);
        $this->assertSame('escalated', $dispute->fresh()->status);
        $this->assertSame('urgent', $dispute->fresh()->priority);

        $disputes->resolveAndClose($dispute->fresh(), 'استرداد 25 ريال لمحفظة العميل', 'بناءً على إيصال الشراء المرفق', $this->super->id, 'resolved');
        $dispute->refresh();
        $this->assertSame('resolved', $dispute->status);
        $this->assertFalse($order->fresh()->is_disputed);
        $this->assertCount(3, $dispute->action_log_json);
    }
}
