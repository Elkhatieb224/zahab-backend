<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedReportFilter extends Model
{
    protected $fillable = [
        'admin_user_id',
        'report_type',
        'name',
        'filters_json',
    ];

    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }
}
