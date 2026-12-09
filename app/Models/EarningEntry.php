<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class EarningEntry extends Model {
    protected $fillable = ['captain_user_id','order_id','assignment_id','kind','gross_sar','commission_sar','net_sar','status','available_at'];
    protected function casts(): array { return ['gross_sar'=>'decimal:2','commission_sar'=>'decimal:2','net_sar'=>'decimal:2','available_at'=>'datetime']; }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function assignment(): BelongsTo { return $this->belongsTo(Assignment::class); }
}
