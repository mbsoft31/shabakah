<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SavedQuery extends Model {
    protected $fillable = ['project_id','name','params','total_results','last_ran_at'];
    protected $casts = ['params' => 'array','last_ran_at' => 'datetime'];

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
}
