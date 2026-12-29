<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class WalletTransaction extends Model {
    public $timestamps = false;
    protected $fillable = ['customer_user_id','type','amount_sar','title','subtitle','payment_id','order_id','created_at'];
    protected function casts(): array { return ['amount_sar'=>'decimal:2','created_at'=>'datetime']; }
    public function customer(): BelongsTo { return $this->belongsTo(User::class,'customer_user_id'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
}
