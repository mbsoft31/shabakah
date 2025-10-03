<?php
namespace Shabakah\Laravel\Console;

use Illuminate\Console\Command;
use Shabakah\Application\Services\SearchService;
use Shabakah\Domain\Models\Project;

class SearchCommand extends Command
{
    protected $signature = 'shabakah:search
                            {project : Project ID}
                            {--name= : Search name}
                            {--q= : Query string}
                            {--year= : Year filter}
                            {--limit=50 : Result limit}';

    protected $description = 'Run a scholarly search and store results for a project.';

    public function handle(SearchService $service): int
    {
        $project = Project::findOrFail((int) $this->argument('project'));

        $params = array_filter([
            'q' => $this->option('q'),
            'year' => $this->option('year'),
            'limit' => (int) $this->option('limit'),
        ]);

        $saved = $service->runAndStore(
            $project->id,
            $this->option('name') ?? ('Search: '.($params['q'] ?? '')),
            $params
        );

        $this->info("Saved query '{$saved->name}' with {$saved->total_results} results.");
        return 0;
    }
}
