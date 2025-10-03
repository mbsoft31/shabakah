<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Summary extends Model {
    protected $fillable = ['summarizable_type','summarizable_id','lang','title','summary','meta'];
    protected $casts = ['meta'=>'array'];

    public function summarizable(): MorphTo { return $this->morphTo(); }
}
