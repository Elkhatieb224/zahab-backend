<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderMessage extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'sender_actor',
        'sender_id',
        'body',
        'image_path',
        'image_source',
        'audio_path',
        'audio_duration_ms',
        'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function capturedInApp(): bool
    {
        return in_array($this->image_source, ['camera', 'in_app_screenshot'], true);
    }
}
