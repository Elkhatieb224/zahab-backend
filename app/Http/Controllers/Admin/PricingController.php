<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PricingRule;
use App\Models\ServiceArea;
use App\Services\Pricing\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PricingController extends Controller
{
    public function index(): View
    {
        return view('admin.pricing.index', [
            'rules' => PricingRule::query()->with(['serviceArea', 'histories.changedBy'])->latest('id')->get(),
            'areas' => ServiceArea::query()->orderBy('name_ar')->get(),
        ]);
    }

    public function store(Request $request, PricingService $pricing): RedirectResponse
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:140'],
            'name_en' => ['nullable', 'string', 'max:140'],
            'service_area_id' => ['nullable', 'exists:service_areas,id'],
            'service_type' => ['nullable', 'string', 'max:32'],
            'price_per_km_sar' => ['required', 'numeric', 'min:0'],
            'min_delivery_fee_sar' => ['required', 'numeric', 'min:0'],
            'service_fee_sar' => ['nullable', 'numeric', 'min:0'],
            'platform_commission_type' => ['required', 'in:percent,fixed'],
            'platform_commission_value' => ['required', 'numeric', 'min:0'],
            'special_order_fee_sar' => ['nullable', 'numeric', 'min:0'],
            'peak_hour_fee_sar' => ['nullable', 'numeric', 'min:0'],
            'min_order_value_sar' => ['nullable', 'numeric', 'min:0'],
            'max_order_value_sar' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'suggested_pricing_enabled' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $pricing->createRule([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'service_area_id' => $data['service_area_id'] ?: null,
            'service_type' => $data['service_type'] ?: null,
            'price_per_km_sar' => $data['price_per_km_sar'],
            'min_delivery_fee_sar' => $data['min_delivery_fee_sar'],
            'service_fee_sar' => $data['service_fee_sar'] ?? 0,
            'platform_commission_type' => $data['platform_commission_type'],
            'platform_commission_value' => $data['platform_commission_value'],
            'special_order_fee_sar' => $data['special_order_fee_sar'] ?? 0,
            'peak_hour_fee_sar' => $data['peak_hour_fee_sar'] ?? 0,
            'min_order_value_sar' => $data['min_order_value_sar'] ?? 0,
            'max_order_value_sar' => $data['max_order_value_sar'] ?: null,
            'effective_from' => $data['effective_from'] ?: now(),
            'effective_to' => $data['effective_to'] ?: null,
            'is_active' => true,
            'suggested_pricing_enabled' => $request->boolean('suggested_pricing_enabled', true),
        ], (int) auth('admin')->id(), $data['reason'] ?? null);

        return back()->with('status', 'تم إنشاء قاعدة التسعير وتوثيق الإصدار الأول.');
    }

    public function update(Request $request, PricingRule $pricingRule, PricingService $pricing): RedirectResponse
    {
        $data = $request->validate([
            'price_per_km_sar' => ['required', 'numeric', 'min:0'],
            'min_delivery_fee_sar' => ['required', 'numeric', 'min:0'],
            'service_fee_sar' => ['nullable', 'numeric', 'min:0'],
            'platform_commission_type' => ['required', 'in:percent,fixed'],
            'platform_commission_value' => ['required', 'numeric', 'min:0'],
            'special_order_fee_sar' => ['nullable', 'numeric', 'min:0'],
            'peak_hour_fee_sar' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'suggested_pricing_enabled' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $pricing->updateRule($pricingRule, [
            'price_per_km_sar' => $data['price_per_km_sar'],
            'min_delivery_fee_sar' => $data['min_delivery_fee_sar'],
            'service_fee_sar' => $data['service_fee_sar'] ?? 0,
            'platform_commission_type' => $data['platform_commission_type'],
            'platform_commission_value' => $data['platform_commission_value'],
            'special_order_fee_sar' => $data['special_order_fee_sar'] ?? 0,
            'peak_hour_fee_sar' => $data['peak_hour_fee_sar'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
            'suggested_pricing_enabled' => $request->boolean('suggested_pricing_enabled'),
        ], (int) auth('admin')->id(), $data['reason']);

        return back()->with('status', 'تم تحديث قاعدة التسعير مع حفظ النسخة التاريخية وعدم التأثير على الطلبات السابقة.');
    }
}
