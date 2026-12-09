<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Captain;
use App\Models\Rating;
use App\Models\Setting;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QualityController extends Controller
{
    public function index(Request $request): View
    {
        $threshold = (int) (Setting::query()->find('quality.low_rating_threshold')?->value_json['value'] ?? 3);

        $ratings = Rating::query()
            ->with(['order.customerProfile', 'order.assignment.captain.captain', 'moderator'])
            ->when($request->filled('direction'), fn ($q) => $q->where('direction', $request->string('direction')->toString()))
            ->when($request->boolean('low_only'), fn ($q) => $q->where('stars', '<=', $threshold))
            ->when($request->boolean('hidden_only'), fn ($q) => $q->whereNotNull('hidden_at'))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $stats = [
            'avg_overall' => round((float) Rating::query()->avg('stars'), 2),
            'total_ratings' => Rating::query()->count(),
            'low_ratings' => Rating::query()->where('stars', '<=', $threshold)->count(),
            'hidden_ratings' => Rating::query()->whereNotNull('hidden_at')->count(),
            'threshold' => $threshold,
        ];

        $lowDrivers = Captain::query()
            ->whereNotNull('rating_avg')
            ->where('rating_avg', '<=', $threshold)
            ->orderBy('rating_avg')
            ->limit(10)
            ->get();

        return view('admin.quality.index', compact('ratings', 'stats', 'lowDrivers'));
    }

    public function moderate(Request $request, Rating $rating, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:hide,unhide,accept_appeal,reject_appeal'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $adminId = (int) auth('admin')->id();
        $before = $rating->only(['hidden_at', 'appeal_status']);

        match ($data['action']) {
            'hide' => $rating->update(['hidden_at' => now(), 'is_flagged' => true, 'moderated_by_admin_id' => $adminId]),
            'unhide' => $rating->update(['hidden_at' => null, 'is_flagged' => false, 'moderated_by_admin_id' => $adminId]),
            'accept_appeal' => $rating->update(['appeal_status' => 'accepted', 'appeal_note' => $data['note'] ?? null, 'hidden_at' => now(), 'moderated_by_admin_id' => $adminId]),
            'reject_appeal' => $rating->update(['appeal_status' => 'rejected', 'appeal_note' => $data['note'] ?? null, 'moderated_by_admin_id' => $adminId]),
        };

        $audit->log('rating.'.$data['action'], 'rating', (string) $rating->id, before: $before, after: $rating->only(['hidden_at', 'appeal_status']), reason: $data['note'] ?? null, actorAdminId: $adminId);

        return back()->with('status', 'تم تحديث حالة التقييم.');
    }
}
