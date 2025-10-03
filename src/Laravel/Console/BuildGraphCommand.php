<?php
namespace Shabakah\Laravel\Console;

use Illuminate\Console\Command;
use Shabakah\Application\Services\GraphService;
use Shabakah\Domain\Models\Project;

class BuildGraphCommand extends Command
{
    protected $signature = 'shabakah:graph:build {project : Project ID} {--type=citation}';
    protected $description = 'Build a citation graph snapshot for a project.';

    public function handle(GraphService $service): int
    {
        $project = Project::findOrFail((int) $this->argument('project'));
        $snapshot = $service->buildSnapshot($project, $this->option('type'));
        $this->info("Graph snapshot {$snapshot->id} created with stats: ".json_encode($snapshot->stats));
        return 0;
    }
}
