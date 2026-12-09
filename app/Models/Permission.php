<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Permission extends Model {
    protected $primaryKey = 'code';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['code','module','action','description'];
    public function roles(): BelongsToMany { return $this->belongsToMany(Role::class,'role_permissions','permission_code','role_id'); }
}
