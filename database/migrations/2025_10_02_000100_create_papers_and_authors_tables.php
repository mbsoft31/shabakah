<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('papers', function (Blueprint $t) {
            $t->id();
            $t->string('openalex_id')->nullable()->unique();
            $t->string('s2_id')->nullable()->unique();
            $t->string('doi')->nullable()->unique();
            $t->string('title');
            $t->text('abstract')->nullable();
            $t->json('authors_json')->nullable();
            $t->unsignedSmallInteger('year')->nullable();
            $t->string('venue')->nullable();
            $t->unsignedInteger('citation_count')->default(0);
            $t->json('raw')->nullable();
            // Arabic & analytics extensions
            $t->text('title_ar')->nullable();
            $t->text('abstract_ar')->nullable();
            $t->string('language', 5)->default('en');
            $t->json('research_areas')->nullable();
            $t->json('keywords_ar')->nullable();
            $t->float('citation_velocity_6m')->nullable();
            $t->float('citation_velocity_12m')->nullable();
            $t->float('confidence_score')->nullable();
            $t->boolean('is_preprint')->default(false);
            $t->boolean('is_open_access')->default(false);
            $t->timestamps();

            $t->index(['year','citation_count']);
            $t->index(['language']);
        });

        Schema::create('authors', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('orcid')->nullable()->unique();
            $t->json('affiliations')->nullable();
            $t->timestamps();
        });

        Schema::create('author_paper', function (Blueprint $t) {
            $t->id();
            $t->foreignId('author_id')->constrained()->cascadeOnDelete();
            $t->foreignId('paper_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->nullable();
            $t->timestamps();
        });

        Schema::create('project_paper', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('paper_id')->constrained()->cascadeOnDelete();
            $t->timestamp('added_at')->nullable();
            $t->text('notes')->nullable();
            $t->json('tags')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('project_paper');
        Schema::dropIfExists('author_paper');
        Schema::dropIfExists('authors');
        Schema::dropIfExists('papers');
    }
};
