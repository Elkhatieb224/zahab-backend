<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AdminScope extends Model {
    protected $fillable = ['admin_user_id','scope_type','city_id'];
    public function admin(): BelongsTo { return $this->belongsTo(AdminUser::class,'admin_user_id'); }
}
