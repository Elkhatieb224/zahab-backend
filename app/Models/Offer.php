<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Offer extends Model {
    protected $fillable = ['order_id','search_attempt_id','captain_user_id','price_sar','eta_minutes','distance_km','rating_snapshot','trips_count_snapshot','courier_name_snapshot','is_lowest_price','status','closed_reason','closed_at'];
    protected function casts(): array { return ['price_sar'=>'decimal:2','distance_km'=>'decimal:2','rating_snapshot'=>'decimal:2','is_lowest_price'=>'boolean','closed_at'=>'datetime']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
}
