<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class BankAccount extends Model {
    protected $fillable = ['captain_user_id','iban','bank_name','status','verified_by','verified_at'];
    protected function casts(): array { return ['verified_at'=>'datetime']; }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
    public function verifier(): BelongsTo { return $this->belongsTo(AdminUser::class,'verified_by'); }
}
