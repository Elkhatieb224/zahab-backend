<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
class CarRentalLead extends Model {
    protected $fillable = ['public_id','customer_user_id','phone','payload','status'];
    protected function casts(): array { return ['payload'=>'array']; }
    protected static function booted(): void { static::creating(function (CarRentalLead $l) { if (empty($l->public_id)) { $l->public_id = (string) Str::ulid(); } }); }
    public function customer(): BelongsTo { return $this->belongsTo(User::class, 'customer_user_id'); }
}
