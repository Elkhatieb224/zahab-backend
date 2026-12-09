<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceArea;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ServiceAreaController extends Controller
{
    public function index(): View
    {
        $areas = ServiceArea::query()
            ->withCount(['orders', 'captains', 'pricingRules'])
            ->orderByDesc('orders_count')
            ->get();

        return view('admin.areas.index', compact('areas'));
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48', 'unique:service_areas,code'],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'center_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'center_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'polygon_raw' => ['nullable', 'string'],
            'enabled_services' => ['nullable', 'array'],
        ]);

        $polygon = null;
        if (! empty($data['polygon_raw'])) {
            $decoded = json_decode($data['polygon_raw'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return back()->withErrors('صيغة JSON للمضلع الجغرافي غير صحيحة.');
            }
            $polygon = $decoded;
        }

        $area = ServiceArea::query()->create([
            'code' => strtoupper(trim($data['code'])),
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'center_lat' => $data['center_lat'] ?? null,
            'center_lng' => $data['center_lng'] ?? null,
            'polygon_json' => $polygon,
            'enabled_services_json' => $data['enabled_services'] ?? ['storeOrder', 'deliverItem', 'gasWater', 'carPeople', 'carGoods'],
            'is_active' => true,
        ]);

        $audit->log('area.create', 'service_area', (string) $area->id, after: $area->only(['code', 'name_ar', 'is_active']), actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم إضافة منطقة التغطية بنجاح.');
    }

    public function toggle(ServiceArea $area, AuditLogger $audit): RedirectResponse
    {
        $before = ['is_active' => $area->is_active];
        $area->update(['is_active' => ! $area->is_active]);
        $audit->log('area.toggle', 'service_area', (string) $area->id, before: $before, after: ['is_active' => $area->is_active], actorAdminId: (int) auth('admin')->id());

        return back()->with('status', 'تم تحديث حالة المنطقة.');
    }
}
