<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SupportMessage extends Model {
    public $timestamps = false;
    protected $fillable = ['ticket_id','author_actor','author_id','body','created_at'];
    protected function casts(): array { return ['created_at'=>'datetime']; }
    public function ticket(): BelongsTo { return $this->belongsTo(SupportTicket::class,'ticket_id'); }
}
