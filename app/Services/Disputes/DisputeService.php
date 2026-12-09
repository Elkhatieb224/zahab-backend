<?php

namespace App\Services\Disputes;

use App\Models\Dispute;
use App\Models\Order;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DisputeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function open(array $data, ?int $adminId = null): Dispute
    {
        return DB::transaction(function () use ($data, $adminId) {
            $log = [[
                'action' => 'opened',
                'by_admin_id' => $adminId,
                'note' => 'تم فتح النزاع/الشكوى',
                'at' => now()->toIso8601String(),
            ]];

            $dispute = Dispute::query()->create([
                'ticket_id' => $data['ticket_id'] ?? null,
                'order_id' => $data['order_id'] ?? null,
                'complainant_type' => $data['complainant_type'],
                'complainant_user_id' => $data['complainant_user_id'],
                'issue_type' => $data['issue_type'],
                'priority' => $data['priority'] ?? 'medium',
                'status' => 'open',
                'disputed_amount_sar' => $data['disputed_amount_sar'] ?? null,
                'assignee_admin_id' => $data['assignee_admin_id'] ?? $adminId,
                'description' => $data['description'],
                'attachments_json' => $data['attachments_json'] ?? [],
                'action_log_json' => $log,
            ]);

            if ($dispute->order_id) {
                Order::query()->where('id', $dispute->order_id)->update(['is_disputed' => true]);
            }

            $this->audit->log(
                action: 'dispute.open',
                entityType: 'dispute',
                entityId: (string) $dispute->id,
                after: $dispute->only(['reference_number', 'order_id', 'issue_type', 'priority', 'status']),
                actorAdminId: $adminId,
            );

            return $dispute;
        });
    }

    public function escalate(Dispute $dispute, string $reason, int $adminId): Dispute
    {
        if (in_array($dispute->status, ['resolved', 'closed'], true)) {
            throw new InvalidArgumentException('Cannot escalate a closed dispute.');
        }

        $log = $dispute->action_log_json ?? [];
        $log[] = [
            'action' => 'escalated',
            'by_admin_id' => $adminId,
            'note' => $reason,
            'at' => now()->toIso8601String(),
        ];

        $dispute->update([
            'status' => 'escalated',
            'priority' => 'urgent',
            'escalated_at' => now(),
            'action_log_json' => $log,
        ]);

        $this->audit->log(
            action: 'dispute.escalate',
            entityType: 'dispute',
            entityId: (string) $dispute->id,
            after: ['status' => 'escalated', 'priority' => 'urgent'],
            reason: $reason,
            actorAdminId: $adminId,
        );

        return $dispute->refresh();
    }

    public function resolveAndClose(Dispute $dispute, string $finalDecision, string $decisionReason, int $adminId, string $status = 'closed'): Dispute
    {
        if (! in_array($status, ['resolved', 'closed'], true)) {
            throw new InvalidArgumentException('Status must be resolved or closed.');
        }

        if (trim($decisionReason) === '') {
            throw new InvalidArgumentException('Decision reason is required to close a dispute.');
        }

        return DB::transaction(function () use ($dispute, $finalDecision, $decisionReason, $adminId, $status) {
            $log = $dispute->action_log_json ?? [];
            $log[] = [
                'action' => $status,
                'by_admin_id' => $adminId,
                'note' => $finalDecision.' — '.$decisionReason,
                'at' => now()->toIso8601String(),
            ];

            $dispute->update([
                'status' => $status,
                'final_decision' => $finalDecision,
                'decision_reason' => $decisionReason,
                'closed_at' => now(),
                'closed_by_admin_id' => $adminId,
                'action_log_json' => $log,
            ]);

            if ($dispute->order_id) {
                $stillOpen = Dispute::query()
                    ->where('order_id', $dispute->order_id)
                    ->whereNotIn('status', ['resolved', 'closed'])
                    ->exists();
                if (! $stillOpen) {
                    Order::query()->where('id', $dispute->order_id)->update(['is_disputed' => false]);
                }
            }

            $this->audit->log(
                action: 'dispute.'.$status,
                entityType: 'dispute',
                entityId: (string) $dispute->id,
                after: ['status' => $status, 'final_decision' => $finalDecision],
                reason: $decisionReason,
                actorAdminId: $adminId,
            );

            return $dispute->refresh();
        });
    }
}
