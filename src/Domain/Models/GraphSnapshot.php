<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GraphSnapshot extends Model {
    protected $fillable = ['project_id','type','stats','export_path','title_ar','description_ar','analysis_params','modularity_score','temporal_metrics'];
    protected $casts = ['stats'=>'array','analysis_params'=>'array','temporal_metrics'=>'array'];

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function clusters(): HasMany { return $this->hasMany(Cluster::class); }
}
