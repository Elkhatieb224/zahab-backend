<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
class Payment extends Model {
    protected $fillable = ['public_id','customer_user_id','order_id','purpose','method','amount_sar','status','provider','provider_ref','idempotency_key'];
    protected function casts(): array { return ['amount_sar'=>'decimal:2']; }
    protected static function booted(): void { static::creating(function (Payment $p) { if (empty($p->public_id)) { $p->public_id = (string) Str::ulid(); } }); }
    public function customer(): BelongsTo { return $this->belongsTo(User::class,'customer_user_id'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
}
