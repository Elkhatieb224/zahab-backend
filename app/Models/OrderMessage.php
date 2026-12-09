<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class OrderMessage extends Model {
    public $timestamps = false;
    protected $fillable = ['order_id','sender_actor','sender_id','body','created_at'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
}
