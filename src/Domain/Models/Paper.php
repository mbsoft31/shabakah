<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Paper extends Model {
    protected $fillable = [
        'openalex_id','s2_id','doi','title','abstract','authors_json','year','venue','citation_count','raw',
        'title_ar','abstract_ar','language','research_areas','keywords_ar','citation_velocity_6m','citation_velocity_12m','confidence_score','is_preprint','is_open_access'
    ];
    protected $casts = [
        'authors_json'=>'array','raw'=>'array','research_areas'=>'array','keywords_ar'=>'array',
        'is_preprint'=>'boolean','is_open_access'=>'boolean',
        'citation_velocity_6m'=>'float','citation_velocity_12m'=>'float','confidence_score'=>'float',
    ];

    public function authors(): BelongsToMany { return $this->belongsToMany(Author::class, 'author_paper')->withPivot('position')->withTimestamps(); }
}
