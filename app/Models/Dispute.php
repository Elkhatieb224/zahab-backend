<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Dispute extends Model
{
    protected $fillable = [
        'reference_number',
        'ticket_id',
        'order_id',
        'complainant_type',
        'complainant_user_id',
        'issue_type',
        'priority',
        'status',
        'disputed_amount_sar',
        'assignee_admin_id',
        'description',
        'attachments_json',
        'final_decision',
        'decision_reason',
        'action_log_json',
        'escalated_at',
        'closed_at',
        'closed_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'disputed_amount_sar' => 'decimal:2',
            'attachments_json' => 'array',
            'action_log_json' => 'array',
            'escalated_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Dispute $dispute): void {
            if (empty($dispute->reference_number)) {
                $dispute->reference_number = 'DSP-'.strtoupper(Str::random(8));
            }
        });
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function complainant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'complainant_user_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assignee_admin_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'closed_by_admin_id');
    }
}
