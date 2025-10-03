<?php

namespace Shabakah\Laravel;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Support\DeferrableProvider;

use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\Contracts\GraphBuilder;
use Shabakah\Domain\Contracts\GraphAnalytics;
use Shabakah\Domain\Contracts\LlmSummarizer;

use Shabakah\Infrastructure\Scholarly\GatewayRouter;
use Shabakah\Infrastructure\Graph\CoreGraphBuilder;
use Shabakah\Infrastructure\Graph\AlgorithmsAdapter;
use Shabakah\Infrastructure\LLM\LlmManager;

use Shabakah\Application\Services\SearchService;
use Shabakah\Application\Services\GraphService;
use Shabakah\Application\Services\LabelingService;

class ShabakahServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Config
        $this->mergeConfigFrom(__DIR__.'/../Config/shabakah.php', 'shabakah');

        // Bindings
        $this->app->singleton(ScholarlyGateway::class, function($app){
            return new GatewayRouter(config('shabakah.providers'), null, Cache::store());
        });

        $this->app->singleton(GraphBuilder::class, function($app){
            return new CoreGraphBuilder();
        });

        $this->app->singleton(GraphAnalytics::class, function($app){
            return new AlgorithmsAdapter();
        });

        $this->app->singleton(LlmSummarizer::class, function($app){
            return new LlmManager(config('shabakah.llm'));
        });

        // Facade root
        $this->app->singleton('shabakah', function($app){
            return (object) [
                'search'   => $app->make(SearchService::class),
                'graph'    => $app->make(GraphService::class),
                'labeling' => $app->make(LabelingService::class),
            ];
        });
    }

    public function boot(): void
    {
        // Publish config & migrations
        $this->publishes([
            __DIR__.'/../Config/shabakah.php' => config_path('shabakah.php'),
        ], ['config']);

        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->publishes([
            __DIR__.'/../../database/migrations' => database_path('migrations'),
        ], ['migrations']);

        // Commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Shabakah\Laravel\Console\SearchCommand::class,
                \Shabakah\Laravel\Console\BuildGraphCommand::class,
                \Shabakah\Laravel\Console\LabelClustersCommand::class,
                \Shabakah\Laravel\Console\ExportGraphCommand::class,
            ]);
        }
    }
}
