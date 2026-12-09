<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingRuleHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'pricing_rule_id',
        'version',
        'snapshot_json',
        'changed_by_admin_id',
        'change_reason',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_json' => 'array',
            'version' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function pricingRule(): BelongsTo
    {
        return $this->belongsTo(PricingRule::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'changed_by_admin_id');
    }
}
