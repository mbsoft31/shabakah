<?php
namespace Shabakah\Application\Services;

use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\Contracts\PaperRepository;
use Shabakah\Domain\Contracts\ProjectRepository;
use Illuminate\Support\Carbon;
use Shabakah\Domain\Models\SavedQuery;

class SearchService
{
    public function __construct(
        private ScholarlyGateway $gw,
        private PaperRepository $papers,
        private ProjectRepository $projects
    ){}

    public function runAndStore(int $projectId, string $queryName, array $params): SavedQuery
    {
        $project = $this->projects->find($projectId);
        $items = iterator_to_array($this->gw->searchWorks($params));

        $saved = $project->savedQueries()->create([
            'name' => $queryName,
            'params' => $params,
            'total_results' => count($items),
            'last_ran_at' => Carbon::now(),
        ]);

        foreach ($items as $dto) {
            $paper = $this->papers->upsertFromDTO($dto);
            $project->papers()->syncWithoutDetaching([$paper->id => ['added_at' => Carbon::now()]]);
        }

        return $saved;
    }
}
