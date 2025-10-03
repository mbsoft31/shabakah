<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Project extends Model {
    protected $fillable = ['name','description','settings'];
    protected $casts = ['settings' => 'array'];

    public function savedQueries(): HasMany { return $this->hasMany(SavedQuery::class); }
    public function papers(): BelongsToMany { return $this->belongsToMany(Paper::class, 'project_paper')->withPivot(['added_at','notes','tags'])->withTimestamps(); }
    public function snapshots(): HasMany { return $this->hasMany(GraphSnapshot::class); }
}
