<?php

namespace App\Services\Captains;

use App\Models\Captain;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CaptainService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function approve(Captain $captain, int $adminId): Captain
    {
        if (! in_array($captain->kyc_status, ['submitted', 'in_review', 'rejected'], true)) {
            throw new InvalidArgumentException('Captain is not reviewable');
        }

        return DB::transaction(function () use ($captain, $adminId) {
            $before = $captain->only(['kyc_status', 'approved_at', 'suspended_at']);

            $captain->fill([
                'kyc_status' => 'approved',
                'kyc_reject_reason' => null,
                'approved_at' => now(),
                'presence' => 'offline',
            ])->save();

            $this->audit->log(
                action: 'captain.approve',
                entityType: 'captain',
                entityId: (string) $captain->user_id,
                before: $before,
                after: $captain->only(['kyc_status', 'approved_at']),
                actorAdminId: $adminId,
            );

            return $captain->refresh();
        });
    }

    public function reject(Captain $captain, string $reason, int $adminId): Captain
    {
        return DB::transaction(function () use ($captain, $reason, $adminId) {
            $before = $captain->only(['kyc_status', 'kyc_reject_reason']);

            $captain->fill([
                'kyc_status' => 'rejected',
                'kyc_reject_reason' => $reason,
            ])->save();

            $this->audit->log(
                action: 'captain.reject',
                entityType: 'captain',
                entityId: (string) $captain->user_id,
                before: $before,
                after: $captain->only(['kyc_status', 'kyc_reject_reason']),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $captain->refresh();
        });
    }

    public function suspend(Captain $captain, ?string $reason, int $adminId): Captain
    {
        return DB::transaction(function () use ($captain, $reason, $adminId) {
            $before = $captain->only(['kyc_status', 'presence', 'suspended_at']);

            $captain->fill([
                'kyc_status' => 'suspended',
                'presence' => 'offline',
                'suspended_at' => now(),
                'kyc_reject_reason' => $reason,
            ])->save();

            $this->audit->log(
                action: 'captain.suspend',
                entityType: 'captain',
                entityId: (string) $captain->user_id,
                before: $before,
                after: $captain->only(['kyc_status', 'presence', 'suspended_at']),
                reason: $reason,
                actorAdminId: $adminId,
            );

            return $captain->refresh();
        });
    }
}
