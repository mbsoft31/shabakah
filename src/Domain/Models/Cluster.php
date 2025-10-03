<?php
namespace Shabakah\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Cluster extends Model {
    protected $fillable = ['graph_snapshot_id','cluster_index','paper_ids','metrics'];
    protected $casts = ['paper_ids'=>'array','metrics'=>'array'];

    public function snapshot(): BelongsTo { return $this->belongsTo(GraphSnapshot::class); }
    public function summary(): MorphOne { return $this->morphOne(Summary::class, 'summarizable'); }
}
