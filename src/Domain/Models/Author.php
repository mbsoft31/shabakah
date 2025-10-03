<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Author extends Model {
    protected $fillable = ['name','orcid','affiliations'];
    protected $casts = ['affiliations'=>'array'];

    public function papers(): BelongsToMany { return $this->belongsToMany(Paper::class, 'author_paper')->withPivot('position')->withTimestamps(); }
}
