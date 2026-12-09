<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AppNotification extends Model {
    protected $table = 'notifications';
    public $timestamps = false;
    protected $fillable = ['user_id','title','body','is_read','channel','category','data_json','created_at'];
    protected function casts(): array { return ['is_read'=>'boolean','data_json'=>'array','created_at'=>'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
