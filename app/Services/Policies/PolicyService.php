<?php

namespace App\Services\Policies;

use App\Models\Policy;
use App\Models\PolicyAcceptance;
use App\Models\PolicyVersion;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class PolicyService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function rule(string $policyCode, string $key, mixed $default = null): mixed
    {
        $policy = Policy::query()->where('code', $policyCode)->where('is_active', true)->first();
        if (! $policy || ! is_array($policy->rules_json)) {
            return $default;
        }

        return $policy->rules_json[$key] ?? $default;
    }

    /**
     * @param  array<string, mixed>|null  $rules
     */
    public function publishNewVersion(
        Policy $policy,
        string $contentAr,
        ?string $contentEn,
        ?array $rules,
        ?string $effectiveFrom,
        ?string $changelog,
        int $adminId,
    ): PolicyVersion {
        return DB::transaction(function () use ($policy, $contentAr, $contentEn, $rules, $effectiveFrom, $changelog, $adminId) {
            $before = [
                'current_version_id' => $policy->current_version_id,
                'rules_json' => $policy->rules_json,
            ];

            $nextNumber = ((int) PolicyVersion::query()->where('policy_id', $policy->id)->max('version_number')) + 1;

            PolicyVersion::query()
                ->where('policy_id', $policy->id)
                ->where('status', 'published')
                ->update(['status' => 'archived']);

            $mergedRules = $rules ?? $policy->rules_json ?? [];

            $version = PolicyVersion::query()->create([
                'policy_id' => $policy->id,
                'version_number' => $nextNumber,
                'content_ar' => $contentAr,
                'content_en' => $contentEn,
                'rules_json' => $mergedRules,
                'effective_from' => $effectiveFrom ? \Carbon\Carbon::parse($effectiveFrom) : now(),
                'changelog' => $changelog,
                'status' => 'published',
                'published_by_admin_id' => $adminId,
                'published_at' => now(),
            ]);

            $policy->update([
                'current_version_id' => $version->id,
                'rules_json' => $mergedRules,
            ]);

            $this->audit->log(
                action: 'policy.publish',
                entityType: 'policy',
                entityId: (string) $policy->id,
                before: $before,
                after: [
                    'code' => $policy->code,
                    'version_number' => $nextNumber,
                    'rules_json' => $mergedRules,
                ],
                reason: $changelog,
                actorAdminId: $adminId,
            );

            return $version;
        });
    }

    public function recordAcceptance(Policy $policy, int $userId, ?string $ip = null): PolicyAcceptance
    {
        return PolicyAcceptance::query()->firstOrCreate(
            [
                'policy_version_id' => $policy->current_version_id,
                'user_id' => $userId,
            ],
            [
                'policy_id' => $policy->id,
                'accepted_at' => now(),
                'ip' => $ip,
            ]
        );
    }
}
