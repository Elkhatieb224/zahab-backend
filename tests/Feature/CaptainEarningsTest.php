<?php

namespace Tests\Feature;

use App\Models\Captain;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\EarningEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CaptainEarningsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-29 15:00:00', 'Asia/Riyadh'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_earnings_chart_uses_the_captain_ledger_for_the_selected_range(): void
    {
        $user = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966500009901',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        Captain::query()->create([
            'user_id' => $user->id,
            'full_name' => 'سائق الأرباح',
            'driver_type' => Captain::TYPE_INDEPENDENT,
            'vehicle_class' => 'car',
            'kyc_status' => 'approved',
        ]);

        $this->earning($user->id, '40.00', '2026-12-29 10:00:00');
        $this->earning($user->id, '15.00', '2026-12-27 18:00:00');
        $this->earning($user->id, '90.00', '2026-12-20 12:00:00');
        DriverReward::query()->create([
            'captain_user_id' => $user->id,
            'driver_type_snapshot' => 'independent',
            'category' => 'manual',
            'amount_sar' => 10,
            'reason' => 'أداء',
            'approval_status' => 'approved',
            'posting_status' => 'posted',
            'approved_at' => Carbon::parse('2026-12-29 11:00:00', 'Asia/Riyadh'),
        ]);

        Sanctum::actingAs($user);

        $day = $this->getJson('/api/v1/captain/earnings?range=day')->assertOk();
        $day->assertJsonPath('data.period_net_sar', '40.00');
        $day->assertJsonPath('data.period_rewards_sar', '10.00');
        $day->assertJsonPath('data.period_total_sar', '50.00');
        $day->assertJsonPath('data.period_deductions_sar', '0.00');
        $day->assertJsonPath('data.available_sar', '155.00');
        $this->assertCount(7, $day->json('data.chart'));
        $this->assertSame('50.00', $day->json('data.chart.6.net_sar'));
        $this->assertTrue($day->json('data.chart.6.current'));
        $this->assertSame('15.00', $day->json('data.chart.4.net_sar'));

        $week = $this->getJson('/api/v1/captain/earnings?range=week')->assertOk();
        $week->assertJsonPath('data.period_total_sar', '65.00');
        $this->assertSame('س', $week->json('data.chart.0.label'));
        $this->assertSame('15.00', $week->json('data.chart.1.net_sar'));

        $month = $this->getJson('/api/v1/captain/earnings?range=month')->assertOk();
        $month->assertJsonPath('data.period_total_sar', '155.00');
        $this->assertCount(31, $month->json('data.chart'));
        $this->assertSame('90.00', $month->json('data.chart.19.net_sar'));
    }

    public function test_posted_deductions_reduce_the_period_total_and_the_withdrawable_balance(): void
    {
        $user = User::query()->create([
            'actor_type' => 'captain',
            'phone' => '+966500009902',
            'password_hash' => bcrypt('secret123'),
            'status' => 'active',
        ]);
        Captain::query()->create([
            'user_id' => $user->id,
            'full_name' => 'سائق الخصم',
            'driver_type' => Captain::TYPE_INDEPENDENT,
            'vehicle_class' => 'car',
            'kyc_status' => 'approved',
        ]);

        $this->earning($user->id, '40.00', '2026-12-29 10:00:00');
        DriverReward::query()->create([
            'captain_user_id' => $user->id,
            'driver_type_snapshot' => 'independent',
            'category' => 'manual',
            'amount_sar' => 10,
            'reason' => 'أداء',
            'approval_status' => 'approved',
            'posting_status' => 'posted',
            'approved_at' => Carbon::parse('2026-12-29 11:00:00', 'Asia/Riyadh'),
        ]);
        DriverDeduction::query()->create([
            'captain_user_id' => $user->id,
            'driver_type_snapshot' => 'independent',
            'category' => 'admin_deduction',
            'amount_sar' => 6,
            'reason' => 'مخالفة',
            'approval_status' => 'approved',
            'posting_status' => 'posted',
            'approved_at' => Carbon::parse('2026-12-29 12:00:00', 'Asia/Riyadh'),
        ]);
        DriverDeduction::query()->create([
            'captain_user_id' => $user->id,
            'driver_type_snapshot' => 'independent',
            'category' => 'admin_deduction',
            'amount_sar' => 20,
            'reason' => 'غير معتمد',
            'approval_status' => 'pending',
            'posting_status' => 'unposted',
        ]);

        Sanctum::actingAs($user);

        $day = $this->getJson('/api/v1/captain/earnings?range=day')->assertOk();
        $day->assertJsonPath('data.period_rewards_sar', '10.00');
        $day->assertJsonPath('data.period_deductions_sar', '6.00');
        $day->assertJsonPath('data.period_total_sar', '44.00');
        $day->assertJsonPath('data.available_sar', '44.00');
        $this->assertSame('44.00', $day->json('data.chart.6.net_sar'));

        $ledger = $this->getJson('/api/v1/captain/rewards')->assertOk();
        $ledger->assertJsonPath('data.deduction_month_total_sar', '6.00');
        $ledger->assertJsonPath('data.deductions.0.reason', 'مخالفة');
        $ledger->assertJsonPath('data.deductions.0.amount_sar', '6.00');
    }

    private function earning(int $captainUserId, string $net, string $at): void
    {
        $entry = EarningEntry::query()->create([
            'captain_user_id' => $captainUserId,
            'kind' => 'fare',
            'gross_sar' => $net,
            'commission_sar' => 0,
            'net_sar' => $net,
            'status' => 'available',
            'available_at' => Carbon::parse($at, 'Asia/Riyadh'),
        ]);
        $entry->forceFill([
            'created_at' => Carbon::parse($at, 'Asia/Riyadh')->utc(),
            'updated_at' => Carbon::parse($at, 'Asia/Riyadh')->utc(),
        ])->save();
    }
}
