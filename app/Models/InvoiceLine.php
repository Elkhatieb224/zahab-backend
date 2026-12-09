<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InvoiceLine extends Model {
    protected $fillable = ['invoice_id','title','amount_sar','sort_order'];
    protected function casts(): array { return ['amount_sar'=>'decimal:2']; }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
}
