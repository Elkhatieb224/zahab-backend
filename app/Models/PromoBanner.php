<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PromoBanner extends Model {
    protected $fillable = ['badge','title','subtitle','cta_label','asset_path','background_color_hex','status','sort_order','starts_at','ends_at'];
    protected function casts(): array { return ['starts_at'=>'datetime','ends_at'=>'datetime']; }
}
