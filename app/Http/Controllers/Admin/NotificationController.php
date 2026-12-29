<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Models\NotificationTemplate;
use App\Models\ServiceArea;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\CampaignService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(): View
    {
        $campaigns = NotificationCampaign::query()->with(['template', 'creator'])->latest('id')->paginate(20);
        $templates = NotificationTemplate::query()->latest('id')->get();
        $areas = ServiceArea::query()->orderBy('name_ar')->get();
        $customers = Customer::query()->with('user')->orderBy('full_name')->limit(150)->get();
        $drivers = Captain::query()->with('user')->orderBy('full_name')->limit(150)->get();

        return view('admin.notifications.index', compact('campaigns', 'templates', 'areas', 'customers', 'drivers'));
    }

    public function storeTemplate(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', 'unique:notification_templates,code'],
            'name_ar' => ['required', 'string', 'max:120'],
            'event_trigger' => ['nullable', 'string', 'max:64'],
            'title_ar' => ['required', 'string', 'max:180'],
            'title_en' => ['nullable', 'string', 'max:180'],
            'body_ar' => ['required', 'string', 'max:2000'],
            'body_en' => ['nullable', 'string', 'max:2000'],
            'channel' => ['required', 'in:in_app,push,both'],
        ]);

        $template = NotificationTemplate::query()->create($data);
        $audit->log('notification.template.create', 'notification_template', (string) $template->id, after: $template->only(['code', 'name_ar']), actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم حفظ قالب الإشعار.');
    }

    public function sendCampaign(Request $request, CampaignService $campaigns): RedirectResponse
    {
        $data = $request->validate([
            'title_ar' => ['required', 'string', 'max:180'],
            'title_en' => ['nullable', 'string', 'max:180'],
            'body_ar' => ['required', 'string', 'max:2000'],
            'body_en' => ['nullable', 'string', 'max:2000'],
            'template_id' => ['nullable', 'exists:notification_templates,id'],
            'audience_type' => ['required', 'in:all_users,all_customers,specific_customers,all_drivers,company_drivers,independent_drivers,specific_drivers,custom_segment'],
            'user_ids' => ['nullable', 'array', 'required_if:audience_type,specific_customers,specific_drivers'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'service_area_id' => ['nullable', 'exists:service_areas,id'],
            'account_status' => ['nullable', 'in:active,suspended,banned'],
            'registered_from' => ['nullable', 'date'],
            'registered_to' => ['nullable', 'date'],
            'active_within_days' => ['nullable', 'integer', 'min:1'],
            'min_orders' => ['nullable', 'integer', 'min:0'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $filters = array_filter([
            'user_ids' => $data['user_ids'] ?? null,
            'service_area_id' => $data['service_area_id'] ?? null,
            'account_status' => $data['account_status'] ?? null,
            'registered_from' => $data['registered_from'] ?? null,
            'registered_to' => $data['registered_to'] ?? null,
            'active_within_days' => $data['active_within_days'] ?? null,
            'min_orders' => $data['min_orders'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $campaign = $campaigns->createAndDispatch([
            'title_ar' => $data['title_ar'],
            'title_en' => $data['title_en'] ?? null,
            'body_ar' => $data['body_ar'],
            'body_en' => $data['body_en'] ?? null,
            'template_id' => $data['template_id'] ?? null,
            'audience_type' => $data['audience_type'],
            'filters_json' => $filters,
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ], (int) auth('admin')->id());

        return back()->with('status', match ($campaign->status) {
            'scheduled' => 'تمت جدولة حملة الإشعارات بنجاح.',
            'sending' => 'بدأ إرسال الحملة، وستظهر النتيجة في سجل الإرسال.',
            default => "تم إرسال الحملة إلى {$campaign->sent_count} مستلم (فشل: {$campaign->failed_count}).",
        });
    }

    public function retryCampaign(NotificationCampaign $campaign, CampaignService $campaigns): RedirectResponse
    {
        $recovered = $campaigns->retryFailed($campaign, (int) auth('admin')->id());

        return back()->with('status', "تمت إعادة المحاولة بنجاح لـ {$recovered} مستلم.");
    }
}
