<?php

use Scholarly\Factory\AdapterFactory;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Events\Dispatcher;
use Illuminate\Container\Container;

$databaseSupportsSqlite = extension_loaded('pdo_sqlite');

if (! defined('SHABAKAH_TESTS_DB_AVAILABLE')) {
    define('SHABAKAH_TESTS_DB_AVAILABLE', $databaseSupportsSqlite);
}

if ($databaseSupportsSqlite) {
    $capsule = new Capsule();
    $capsule->addConnection([
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ], 'default');

    $capsule->setEventDispatcher(new Dispatcher(new Container()));
    $capsule->setAsGlobal();
    $capsule->bootEloquent();

    $schema = $capsule->schema();

    foreach (['summaries', 'clusters', 'graph_snapshots', 'saved_queries', 'project_paper', 'papers', 'projects'] as $table) {
        if ($schema->hasTable($table)) {
            $schema->drop($table);
        }
    }

    $schema->create('projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->text('description')->nullable();
        $table->json('settings')->nullable();
        $table->timestamps();
    });

    $schema->create('papers', function (Blueprint $table): void {
        $table->id();
        $table->string('openalex_id')->nullable()->unique();
        $table->string('s2_id')->nullable()->unique();
        $table->string('doi')->nullable()->unique();
        $table->string('title');
        $table->text('abstract')->nullable();
        $table->json('authors_json')->nullable();
        $table->unsignedSmallInteger('year')->nullable();
        $table->string('venue')->nullable();
        $table->unsignedInteger('citation_count')->default(0);
        $table->json('raw')->nullable();
        $table->text('title_ar')->nullable();
        $table->text('abstract_ar')->nullable();
        $table->string('language', 5)->default('en');
        $table->json('research_areas')->nullable();
        $table->json('keywords_ar')->nullable();
        $table->float('citation_velocity_6m')->nullable();
        $table->float('citation_velocity_12m')->nullable();
        $table->float('confidence_score')->nullable();
        $table->boolean('is_preprint')->default(false);
        $table->boolean('is_open_access')->default(false);
        $table->timestamps();
    });

    $schema->create('project_paper', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('project_id');
        $table->unsignedBigInteger('paper_id');
        $table->timestamp('added_at')->nullable();
        $table->text('notes')->nullable();
        $table->json('tags')->nullable();
        $table->timestamps();
    });

    $schema->create('saved_queries', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('project_id');
        $table->string('name');
        $table->json('params')->nullable();
        $table->unsignedInteger('total_results')->default(0);
        $table->timestamp('last_ran_at')->nullable();
        $table->timestamps();
    });

    $schema->create('graph_snapshots', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('project_id');
        $table->string('type');
        $table->json('stats')->nullable();
        $table->string('export_path')->nullable();
        $table->string('title_ar')->nullable();
        $table->text('description_ar')->nullable();
        $table->json('analysis_params')->nullable();
        $table->float('modularity_score')->nullable();
        $table->json('temporal_metrics')->nullable();
        $table->timestamps();
    });

    $schema->create('clusters', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('graph_snapshot_id');
        $table->unsignedInteger('cluster_index');
        $table->json('paper_ids');
        $table->json('metrics')->nullable();
        $table->timestamps();
    });

    $schema->create('summaries', function (Blueprint $table): void {
        $table->id();
        $table->string('summarizable_type');
        $table->unsignedBigInteger('summarizable_id');
        $table->string('lang', 5);
        $table->string('title')->nullable();
        $table->text('summary')->nullable();
        $table->json('meta')->nullable();
        $table->timestamps();
    });
}

uses()->beforeEach(function () use ($databaseSupportsSqlite): void {
    AdapterFactory::make()->reset();

    if ($databaseSupportsSqlite) {
        Capsule::connection()->beginTransaction();
    }
});

uses()->afterEach(function () use ($databaseSupportsSqlite): void {
    if ($databaseSupportsSqlite) {
        $connection = Capsule::connection();
        while ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
    }
});
