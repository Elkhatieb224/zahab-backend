<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Policy extends Model
{
    protected $fillable = [
        'code',
        'title_ar',
        'title_en',
        'audience',
        'current_version_id',
        'is_active',
        'requires_acceptance',
        'rules_json',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_acceptance' => 'boolean',
            'rules_json' => 'array',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class)->orderByDesc('version_number');
    }

    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(PolicyVersion::class, 'current_version_id');
    }

    public function acceptances(): HasMany
    {
        return $this->hasMany(PolicyAcceptance::class);
    }
}
