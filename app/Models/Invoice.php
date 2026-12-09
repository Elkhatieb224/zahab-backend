<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Invoice extends Model {
    protected $fillable = ['order_id','status','subtotal_sar','submitted_at','decided_at'];
    protected function casts(): array { return ['subtotal_sar'=>'decimal:2','submitted_at'=>'datetime','decided_at'=>'datetime']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function lines(): HasMany { return $this->hasMany(InvoiceLine::class); }
}
