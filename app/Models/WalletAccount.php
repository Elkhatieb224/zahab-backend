<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class WalletAccount extends Model {
    protected $primaryKey = 'customer_user_id';
    public $incrementing = false;
    protected $fillable = ['customer_user_id','balance_sar'];
    protected function casts(): array { return ['balance_sar'=>'decimal:2']; }
    public function customer(): BelongsTo { return $this->belongsTo(User::class,'customer_user_id'); }
    public function transactions(): HasMany { return $this->hasMany(WalletTransaction::class,'customer_user_id','customer_user_id'); }
}
