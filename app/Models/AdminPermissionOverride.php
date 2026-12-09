<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AdminPermissionOverride extends Model {
    protected $fillable = ['admin_user_id','permission_code','effect','reason','expires_at','created_by'];
    protected function casts(): array { return ['expires_at'=>'datetime']; }
    public function admin(): BelongsTo { return $this->belongsTo(AdminUser::class,'admin_user_id'); }
    public function permission(): BelongsTo { return $this->belongsTo(Permission::class,'permission_code','code'); }
    public function creator(): BelongsTo { return $this->belongsTo(AdminUser::class,'created_by'); }
}
