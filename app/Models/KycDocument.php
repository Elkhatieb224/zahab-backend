<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class KycDocument extends Model {
    protected $fillable = ['captain_user_id','doc_type','storage_key','original_name','mime_type','size_bytes','status','review_note','reviewed_by','reviewed_at'];
    protected function casts(): array { return ['reviewed_at'=>'datetime']; }
    public function captain(): BelongsTo { return $this->belongsTo(User::class,'captain_user_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(AdminUser::class,'reviewed_by'); }
}
