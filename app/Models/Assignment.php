<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assignment extends Model {
    protected $fillable = ['order_id','offer_id','captain_user_id','vehicle_id','status','slot_key','assigned_at','activated_at','completed_at'];
    protected function casts(): array { return ['assigned_at'=>'datetime','activated_at'=>'datetime','completed_at'=>'datetime']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function offer(): BelongsTo { return $this->belongsTo(Offer::class); }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
    public function captainProfile(): BelongsTo { return $this->belongsTo(Captain::class, 'captain_user_id', 'user_id'); }
    public function vehicle(): BelongsTo { return $this->belongsTo(Vehicle::class); }
}
