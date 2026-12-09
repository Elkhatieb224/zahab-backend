<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Vehicle extends Model {
    protected $fillable = ['captain_user_id','vehicle_class','plate','details','status','is_current'];
    protected function casts(): array { return ['is_current'=>'boolean']; }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
}
