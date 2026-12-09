<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\DriverSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Audit\AuditLogger;
use App\Services\Policies\PolicyService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class SubscriptionController extends Controller
{
    public function index(PolicyService $policies): View
    {
        $plans = SubscriptionPlan::query()->withCount('subscriptions')->latest('id')->get();
        $subscriptions = DriverSubscription::query()->with(['captain', 'plan'])->latest('id')->paginate(25);
        $expiringSoon = DriverSubscription::query()
            ->with(['captain', 'plan'])
            ->where('status', 'active')
            ->whereBetween('ends_at', [now(), now()->addDays(7)])
            ->get();

        $drivers = Captain::query()->with('user')->where('kyc_status', 'approved')->orderBy('full_name')->get();
        $policyRules = [
            'enabled_for_independent' => (bool) $policies->rule('subscriptions_policy', 'enabled_for_independent', true),
            'enabled_for_company' => (bool) $policies->rule('subscriptions_policy', 'enabled_for_company', false),
            'mandatory' => (bool) $policies->rule('subscriptions_policy', 'mandatory', false),
        ];

        return view('admin.subscriptions.index', compact('plans', 'subscriptions', 'expiringSoon', 'drivers', 'policyRules'));
    }

    public function storePlan(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48', 'unique:subscription_plans,code'],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'driver_type' => ['required', 'in:independent,company,all'],
            'price_sar' => ['required', 'numeric', 'min:0'],
            'duration_days' => ['required', 'integer', 'min:1'],
            'features' => ['nullable', 'string', 'max:1000'],
            'max_orders' => ['nullable', 'integer', 'min:1'],
        ]);

        $plan = SubscriptionPlan::query()->create([
            'code' => strtoupper(trim($data['code'])),
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'driver_type' => $data['driver_type'],
            'price_sar' => $data['price_sar'],
            'duration_days' => $data['duration_days'],
            'features_json' => ! empty($data['features']) ? array_values(array_filter(array_map('trim', explode("\n", $data['features'])))) : [],
            'usage_limits_json' => ! empty($data['max_orders']) ? ['max_orders' => (int) $data['max_orders']] : [],
            'is_active' => true,
        ]);

        $audit->log('subscription.plan.create', 'subscription_plan', (string) $plan->id, after: $plan->toArray(), actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم إنشاء باقة الاشتراك بنجاح.');
    }

    public function subscribe(Request $request, SubscriptionService $service): RedirectResponse
    {
        $data = $request->validate([
            'captain_user_id' => ['required', 'exists:captains,user_id'],
            'plan_id' => ['required', 'exists:subscription_plans,id'],
            'payment_ref' => ['nullable', 'string', 'max:80'],
            'auto_renew' => ['nullable', 'boolean'],
        ]);

        $captain = Captain::query()->findOrFail($data['captain_user_id']);
        $plan = SubscriptionPlan::query()->findOrFail($data['plan_id']);

        try {
            $service->subscribe($captain, $plan, (int) auth('admin')->id(), $data['payment_ref'] ?? null, (bool) ($data['auto_renew'] ?? false));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'تم تفعيل اشتراك السائق وتسجيل المدفوعات.');
    }

    public function renew(DriverSubscription $subscription, SubscriptionService $service): RedirectResponse
    {
        $service->renew($subscription, (int) auth('admin')->id());

        return back()->with('status', 'تم تجديد اشتراك السائق.');
    }

    public function updateStatus(Request $request, DriverSubscription $subscription, SubscriptionService $service): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,paused,expired,cancelled'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $service->changeStatus($subscription, $data['status'], (int) auth('admin')->id(), $data['reason'] ?? null);

        return back()->with('status', 'تم تحديث حالة الاشتراك.');
    }
}
