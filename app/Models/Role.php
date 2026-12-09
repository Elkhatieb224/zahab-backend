<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Role extends Model {
    protected $fillable = ['code','name_ar','status'];
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            'role_permissions',
            'role_id',
            'permission_code',
            'id',
            'code',
        );
    }
    public function admins(): BelongsToMany { return $this->belongsToMany(AdminUser::class,'admin_user_roles'); }
}
