<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    protected $fillable = [
        'public_id',
        'source',
        'issue_type',
        'opener_user_id',
        'order_id',
        'status',
        'priority',
        'assignee_admin_id',
        'subject',
        'disputed_amount_sar',
        'decision',
        'decision_reason',
        'escalated_at',
        'resolved_at',
        'resolved_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'disputed_amount_sar' => 'decimal:2',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SupportTicket $t): void {
            if (empty($t->public_id)) {
                $t->public_id = (string) Str::ulid();
            }
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class, 'ticket_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'assignee_admin_id');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opener_user_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null) {
            return parent::resolveRouteBinding($value, $field);
        }

        if (is_numeric($value)) {
            return static::query()->where(function ($q) use ($value): void {
                $q->where('id', (int) $value)->orWhere('public_id', $value);
            })->firstOrFail();
        }

        return static::query()->where('public_id', $value)->firstOrFail();
    }
}
