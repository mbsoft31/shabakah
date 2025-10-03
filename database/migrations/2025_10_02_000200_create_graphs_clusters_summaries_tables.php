<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('graph_snapshots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('type');
            $t->json('stats')->nullable();
            $t->string('export_path')->nullable();
            $t->string('title_ar')->nullable();
            $t->text('description_ar')->nullable();
            $t->json('analysis_params')->nullable();
            $t->float('modularity_score')->nullable();
            $t->json('temporal_metrics')->nullable();
            $t->timestamps();
        });

        Schema::create('clusters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('graph_snapshot_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('cluster_index');
            $t->json('paper_ids');
            $t->json('metrics')->nullable();
            $t->timestamps();
        });

        Schema::create('summaries', function (Blueprint $t) {
            $t->id();
            $t->morphs('summarizable');
            $t->string('lang', 5)->default('en');
            $t->string('title')->nullable();
            $t->text('summary')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('summaries');
        Schema::dropIfExists('clusters');
        Schema::dropIfExists('graph_snapshots');
    }
};
