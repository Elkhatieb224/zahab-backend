<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
class Address extends Model {
    use SoftDeletes;
    protected $fillable = ['customer_user_id','label','details','is_default','lat','lng'];
    protected function casts(): array { return ['is_default'=>'boolean','lat'=>'decimal:7','lng'=>'decimal:7']; }
    public function customer(): BelongsTo { return $this->belongsTo(User::class,'customer_user_id'); }
}
