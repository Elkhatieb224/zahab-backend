<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\DriverDeduction;
use App\Models\DriverReward;
use App\Models\RewardRule;
use App\Services\Audit\AuditLogger;
use App\Services\Rewards\RewardPenaltyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

class RewardPenaltyController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->string('tab')->toString() ?: 'rewards';

        $rewards = DriverReward::query()
            ->with(['captain', 'creator', 'approver'])
            ->when($request->filled('driver_type'), fn ($q) => $q->where('driver_type_snapshot', $request->string('driver_type')->toString()))
            ->when($request->filled('approval_status'), fn ($q) => $q->where('approval_status', $request->string('approval_status')->toString()))
            ->latest('id')
            ->paginate(20, ['*'], 'rewards_page')
            ->withQueryString();

        $deductions = DriverDeduction::query()
            ->with(['captain', 'creator', 'approver'])
            ->when($request->filled('driver_type'), fn ($q) => $q->where('driver_type_snapshot', $request->string('driver_type')->toString()))
            ->when($request->filled('approval_status'), fn ($q) => $q->where('approval_status', $request->string('approval_status')->toString()))
            ->latest('id')
            ->paginate(20, ['*'], 'deductions_page')
            ->withQueryString();

        $rules = RewardRule::query()->latest('id')->get();

        // Driver filtering + completed orders count within the selected date range (approved drivers only)
        $filters = [
            'q' => trim($request->string('filter_q')->toString()),
            'driver_type' => $request->string('filter_driver_type')->toString() ?: 'all',
            'min_orders' => $request->filled('filter_min_orders') ? max(0, (int) $request->input('filter_min_orders')) : 0,
            'min_rating' => $request->filled('filter_min_rating') ? (float) $request->input('filter_min_rating') : null,
            'from' => $request->string('filter_from')->toString() ?: now()->subDays(30)->toDateString(),
            'to' => $request->string('filter_to')->toString() ?: now()->toDateString(),
            'reward_amount' => $request->filled('target_amount') ? (float) $request->input('target_amount') : 100.00,
        ];

        $periodCounts = DB::table('assignments')
            ->join('orders', 'orders.id', '=', 'assignments.order_id')
            ->where('orders.status', 'completed')
            ->whereDate(DB::raw('COALESCE(orders.completed_at, orders.created_at)'), '>=', $filters['from'])
            ->whereDate(DB::raw('COALESCE(orders.completed_at, orders.created_at)'), '<=', $filters['to'])
            ->groupBy('assignments.captain_user_id')
            ->selectRaw('assignments.captain_user_id, COUNT(DISTINCT orders.id) as completed_in_period')
            ->pluck('completed_in_period', 'captain_user_id');

        $allDrivers = Captain::query()
            ->where('kyc_status', 'approved')
            ->with('user')
            ->orderBy('full_name')
            ->get()
            ->map(function (Captain $c) use ($periodCounts) {
                $c->setAttribute('period_orders_count', (int) ($periodCounts[$c->user_id] ?? 0));
                return $c;
            });

        $filteredDrivers = $allDrivers->filter(function (Captain $c) use ($filters) {
            if ($filters['driver_type'] !== 'all' && ($c->driver_type ?: Captain::TYPE_INDEPENDENT) !== $filters['driver_type']) {
                return false;
            }
            if ($filters['q'] !== '') {
                $needle = mb_strtolower($filters['q']);
                $haystack = mb_strtolower(($c->full_name ?? '') . ' ' . ($c->user?->phone ?? ''));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }
            if ($filters['min_rating'] !== null && (float) ($c->rating_avg ?? 0) < $filters['min_rating']) {
                return false;
            }
            if ($filters['min_orders'] > 0 && (int) $c->getAttribute('period_orders_count') < $filters['min_orders']) {
                return false;
            }

            return true;
        })->values();

        $drivers = $allDrivers;

        return view('admin.rewards.index', compact(
            'tab',
            'rewards',
            'deductions',
            'rules',
            'drivers',
            'filteredDrivers',
            'filters',
        ));
    }

    public function decideTargetDriver(Request $request, RewardPenaltyService $service, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'captain_user_id' => ['required', 'integer', 'exists:captains,user_id'],
            'decision' => ['required', 'in:grant,reject'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'target_orders' => ['required', 'integer', 'min:1'],
            'period_from' => ['required', 'date'],
            'period_to' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
            'auto_approve' => ['nullable', 'boolean'],
        ]);

        $captain = Captain::query()->findOrFail((int) $data['captain_user_id']);
        $adminId = (int) auth('admin')->id();
        $baseReason = sprintf(
            'مكافأة تحقيق تارجت %d طلب خلال الفترة (%s إلى %s)',
            (int) $data['target_orders'],
            $data['period_from'],
            $data['period_to'],
        );

        if ($data['decision'] === 'reject') {
            $rejectReason = trim((string) ($data['reason'] ?? ''));
            if ($rejectReason === '') {
                return back()->withErrors('يرجى إدخال سبب رفض المكافأة للسائق.');
            }

            $reward = DriverReward::query()->create([
                'idempotency_key' => 'target-reject-' . $captain->user_id . '-' . Str::ulid(),
                'captain_user_id' => $captain->user_id,
                'driver_type_snapshot' => $captain->driver_type ?: Captain::TYPE_INDEPENDENT,
                'category' => 'orders_count',
                'calc_type' => 'fixed',
                'amount_sar' => $data['amount_sar'],
                'reason' => $baseReason . ' — سبب الرفض: ' . $rejectReason,
                'due_date' => now()->toDateString(),
                'approval_status' => 'rejected',
                'posting_status' => 'unposted',
                'created_by_admin_id' => $adminId,
                'approved_by_admin_id' => $adminId,
                'approved_at' => now(),
            ]);

            $audit->log(
                action: 'reward.target.rejected',
                entityType: 'driver_reward',
                entityId: (string) $reward->id,
                after: $reward->toArray(),
                reason: $rejectReason,
                actorAdminId: $adminId,
            );

            return back()->with('status', "تم رفض مكافأة التارجت للسائق ({$captain->full_name}) وتوثيق السبب.");
        }

        try {
            $service->createRewards(
                [
                    'category' => 'orders_count',
                    'calc_type' => 'fixed',
                    'amount_sar' => $data['amount_sar'],
                    'reason' => trim((string) ($data['reason'] ?: $baseReason)),
                    'due_date' => now()->toDateString(),
                ],
                [$captain->user_id],
                $adminId,
                (bool) ($data['auto_approve'] ?? true),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', "تم منح مكافأة التارجت للسائق ({$captain->full_name}) بنجاح.");
    }

    public function storeReward(Request $request, RewardPenaltyService $service): RedirectResponse
    {
        $data = $request->validate([
            'target_mode' => ['required', 'in:specific,all,company,independent'],
            'captain_user_ids' => ['nullable', 'array'],
            'captain_user_ids.*' => ['integer', 'exists:captains,user_id'],
            'category' => ['required', 'string', 'max:48'],
            'calc_type' => ['required', 'in:fixed,percent'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'reason' => ['required', 'string', 'max:500'],
            'due_date' => ['nullable', 'date'],
            'auto_approve' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $ids = $this->resolveTargetIds($data['target_mode'], $data['captain_user_ids'] ?? []);
        $attachment = $request->hasFile('attachment')
            ? $request->file('attachment')->store('rewards', 'local')
            : null;

        try {
            $created = $service->createRewards(
                array_merge($data, ['attachment_path' => $attachment]),
                $ids,
                (int) auth('admin')->id(),
                (bool) ($data['auto_approve'] ?? false),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', "تم إنشاء {$created->count()} مكافأة مالية بنجاح.");
    }

    public function approveReward(DriverReward $reward, RewardPenaltyService $service): RedirectResponse
    {
        try {
            $service->approveReward($reward, (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم اعتماد المكافأة وترحيلها للدفتر المالي.');
    }

    public function rejectReward(Request $request, DriverReward $reward, RewardPenaltyService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $service->rejectReward($reward, $data['reason'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم رفض المكافأة.');
    }

    public function reverseReward(Request $request, DriverReward $reward, RewardPenaltyService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $service->reverseReward($reward, $data['reason'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إلغاء المكافأة عبر قيد عكسي موثق.');
    }

    public function storeDeduction(Request $request, RewardPenaltyService $service): RedirectResponse
    {
        $data = $request->validate([
            'target_mode' => ['required', 'in:specific,all,company,independent'],
            'captain_user_ids' => ['nullable', 'array'],
            'captain_user_ids.*' => ['integer', 'exists:captains,user_id'],
            'category' => ['required', 'string', 'max:48'],
            'calc_type' => ['required', 'in:fixed,percent'],
            'amount_sar' => ['required', 'numeric', 'min:0.01'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'reason' => ['required', 'string', 'max:500'],
            'due_date' => ['nullable', 'date'],
            'auto_approve' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $ids = $this->resolveTargetIds($data['target_mode'], $data['captain_user_ids'] ?? []);
        $attachment = $request->hasFile('attachment')
            ? $request->file('attachment')->store('deductions', 'local')
            : null;

        try {
            $created = $service->createDeductions(
                array_merge($data, ['attachment_path' => $attachment]),
                $ids,
                (int) auth('admin')->id(),
                (bool) ($data['auto_approve'] ?? false),
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', "تم تسجيل {$created->count()} خصم مالي بنجاح.");
    }

    public function approveDeduction(DriverDeduction $deduction, RewardPenaltyService $service): RedirectResponse
    {
        try {
            $service->approveDeduction($deduction, (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم اعتماد الخصم وترحيله للدفتر المالي.');
    }

    public function reverseDeduction(Request $request, DriverDeduction $deduction, RewardPenaltyService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $service->reverseDeduction($deduction, $data['reason'], (int) auth('admin')->id());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم إلغاء الخصم عبر قيد عكسي موثق.');
    }

    public function storeRule(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:140'],
            'name_en' => ['nullable', 'string', 'max:140'],
            'target_driver_type' => ['required', 'in:all,company,independent'],
            'trigger_type' => ['required', 'in:orders_count,rating_threshold,commitment,seasonal'],
            'min_trips' => ['nullable', 'integer', 'min:1'],
            'min_rating' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'reward_amount_sar' => ['required', 'numeric', 'min:0.01'],
            'requires_approval' => ['nullable', 'boolean'],
        ]);

        $rule = RewardRule::query()->create([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'target_driver_type' => $data['target_driver_type'],
            'trigger_type' => $data['trigger_type'],
            'conditions_json' => array_filter([
                'min_trips' => $data['min_trips'] ?? null,
                'min_rating' => $data['min_rating'] ?? null,
            ], fn ($v) => $v !== null),
            'reward_amount_sar' => $data['reward_amount_sar'],
            'requires_approval' => (bool) ($data['requires_approval'] ?? true),
            'is_active' => true,
            'created_by_admin_id' => (int) auth('admin')->id(),
        ]);

        $audit->log('reward_rule.create', 'reward_rule', (string) $rule->id, after: $rule->toArray(), actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم إنشاء قاعدة المكافآت التلقائية.');
    }

    public function runRule(RewardRule $rule, RewardPenaltyService $service): RedirectResponse
    {
        $count = $service->runRule($rule, (int) auth('admin')->id(), now()->format('Y-m-d'));

        return back()->with('status', "تم تشغيل القاعدة وإنشاء {$count} مكافأة بانتظار المراجعة والاعتماد.");
    }

    /**
     * @param  list<int|string>  $selectedIds
     * @return list<int>
     */
    private function resolveTargetIds(string $mode, array $selectedIds): array
    {
        return match ($mode) {
            'all' => Captain::query()->where('kyc_status', 'approved')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            'company' => Captain::query()->where('kyc_status', 'approved')->where('driver_type', Captain::TYPE_COMPANY)->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            'independent' => Captain::query()->where('kyc_status', 'approved')->where('driver_type', Captain::TYPE_INDEPENDENT)->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            default => array_map('intval', $selectedIds),
        };
    }
}
