<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\ServiceArea;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        $coupons = Coupon::query()
            ->with('serviceArea')
            ->withCount('usages')
            ->withSum('usages', 'discount_sar')
            ->latest('id')
            ->paginate(25);

        $analytics = [
            'active_coupons' => Coupon::query()->where('active', true)->count(),
            'total_usages' => CouponUsage::query()->count(),
            'total_discount_cost' => number_format((float) CouponUsage::query()->sum('discount_sar'), 2, '.', ''),
        ];

        $areas = ServiceArea::query()->orderBy('name_ar')->get();

        return view('admin.coupons.index', compact('coupons', 'analytics', 'areas'));
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:coupons,code'],
            'name_ar' => ['nullable', 'string', 'max:120'],
            'campaign_name' => ['nullable', 'string', 'max:120'],
            'discount_type' => ['required', 'in:fixed,percent'],
            'discount_value' => ['required', 'numeric', 'min:0.01'],
            'max_discount_sar' => ['nullable', 'numeric', 'min:0'],
            'min_order_sar' => ['nullable', 'numeric', 'min:0'],
            'service_type' => ['nullable', 'string', 'max:32'],
            'service_area_id' => ['nullable', 'exists:service_areas,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_customer' => ['nullable', 'integer', 'min:1'],
        ]);

        $coupon = Coupon::query()->create(array_merge($data, [
            'code' => strtoupper(trim($data['code'])),
            'min_order_sar' => $data['min_order_sar'] ?? 0,
            'active' => true,
        ]));

        $audit->log('coupon.create', 'coupon', (string) $coupon->id, after: $coupon->toArray(), actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم إنشاء كوبون الخصم بنجاح.');
    }

    public function toggle(Coupon $coupon, AuditLogger $audit): RedirectResponse
    {
        $before = ['active' => $coupon->active];
        $coupon->update(['active' => ! $coupon->active]);
        $audit->log('coupon.toggle', 'coupon', (string) $coupon->id, before: $before, after: ['active' => $coupon->active], actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم تحديث حالة الكوبون.');
    }

    public function destroy(Coupon $coupon, AuditLogger $audit): RedirectResponse
    {
        $coupon->delete();
        $audit->log('coupon.delete', 'coupon', (string) $coupon->id, actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم أرشفة الكوبون.');
    }
}
