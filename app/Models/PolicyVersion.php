<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PolicyVersion extends Model
{
    protected $fillable = [
        'policy_id',
        'version_number',
        'content_ar',
        'content_en',
        'rules_json',
        'effective_from',
        'changelog',
        'status',
        'published_by_admin_id',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'rules_json' => 'array',
            'effective_from' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'published_by_admin_id');
    }
}
