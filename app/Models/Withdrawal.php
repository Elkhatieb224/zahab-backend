<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Withdrawal extends Model {
    protected $fillable = ['captain_user_id','bank_account_id','amount_sar','status','bank_reference','decided_by','paid_by','decided_at','paid_at'];
    protected function casts(): array { return ['amount_sar'=>'decimal:2','decided_at'=>'datetime','paid_at'=>'datetime']; }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
    public function bankAccount(): BelongsTo { return $this->belongsTo(BankAccount::class); }
    public function decidedBy(): BelongsTo { return $this->belongsTo(AdminUser::class, 'decided_by'); }
    public function paidBy(): BelongsTo { return $this->belongsTo(AdminUser::class, 'paid_by'); }
}
