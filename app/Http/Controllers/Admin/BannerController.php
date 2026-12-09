<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PromoBanner;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BannerController extends Controller
{
    public function index(): View
    {
        return view('admin.banners.index', [
            'banners' => PromoBanner::query()->orderBy('sort_order')->orderByDesc('id')->paginate(25),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:180'],
            'badge' => ['nullable', 'string', 'max:40'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'background_color_hex' => ['nullable', 'string', 'max:16'],
            'status' => ['required', 'in:draft,published,archived'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            $data['asset_path'] = $request->file('image')->store('banners', 'public');
        }
        unset($data['image']);

        $banner = PromoBanner::query()->create($data);

        $audit->log(
            action: 'content.banner.create',
            entityType: 'promo_banner',
            entityId: (string) $banner->id,
            after: $data,
            actorAdminId: auth('admin')->id(),
        );

        return back()->with('status', 'تم إنشاء البنر.');
    }
}
