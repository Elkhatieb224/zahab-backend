<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Policy;
use App\Services\Policies\PolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PolicyController extends Controller
{
    public function index(): View
    {
        $policies = Policy::query()
            ->with(['currentVersion.publisher'])
            ->withCount(['versions', 'acceptances'])
            ->orderBy('id')
            ->get();

        return view('admin.policies.index', compact('policies'));
    }

    public function show(Policy $policy): View
    {
        $policy->load(['versions.publisher', 'currentVersion']);

        return view('admin.policies.show', compact('policy'));
    }

    public function publish(Request $request, Policy $policy, PolicyService $service): RedirectResponse
    {
        $data = $request->validate([
            'target_audience' => ['nullable', 'in:all,customers,drivers,company_drivers,independent_drivers'],
            'content_ar' => ['required', 'string'],
            'effective_from' => ['nullable', 'date'],
            'changelog' => ['required', 'string', 'max:500'],
            'requires_acceptance' => ['nullable', 'boolean'],
        ]);

        $updates = ['requires_acceptance' => $request->boolean('requires_acceptance')];
        if (! empty($data['target_audience'])) {
            $updates['target_audience'] = $data['target_audience'];
        }
        $policy->update($updates);

        $service->publishNewVersion(
            $policy,
            $data['content_ar'],
            $policy->currentVersion?->content_en,
            $policy->rules_json ?? [],
            $data['effective_from'] ?? null,
            $data['changelog'],
            (int) auth('admin')->id(),
        );

        return back()->with('status', 'تم إصدار ونشر النسخة الجديدة من السياسة بنجاح.');
    }
}
