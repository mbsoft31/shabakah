<?php

use Shabakah\Application\Services\SearchService;
use Shabakah\Application\Services\GraphService;
use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\DTO\PaperDTO;
use Shabakah\Domain\Models\Paper;
use Shabakah\Domain\Models\Project;
use Shabakah\Domain\Models\SavedQuery;
use Shabakah\Domain\Repositories\EloquentPaperRepository;
use Shabakah\Domain\Repositories\EloquentProjectRepository;
use Shabakah\Infrastructure\Graph\AlgorithmsAdapter;
use Shabakah\Infrastructure\Graph\CoreGraphBuilder;

if (! SHABAKAH_TESTS_DB_AVAILABLE) {
    test('search feature requires sqlite', function (): void {
        $this->markTestSkipped('SQLite PDO extension not available in test runtime.');
    });

    return;
}

class SearchGatewayFake implements ScholarlyGateway
{
    /**
     * @param list<array<string, mixed>> $searchResults
     * @param list<array{from:string,to:string}> $edges
     */
    public function __construct(
        private array $searchResults,
        private array $edges
    ) {
    }

    /** @return iterable<PaperDTO> */
    public function searchWorks(array $params): iterable
    {
        foreach ($this->searchResults as $result) {
            yield new PaperDTO(
                openalex_id: $result['openalex_id'] ?? null,
                s2_id: $result['s2_id'] ?? null,
                doi: $result['doi'] ?? null,
                title: $result['title'],
                abstract: $result['abstract'] ?? null,
                year: $result['year'] ?? null,
                venue: $result['venue'] ?? null,
                authors: $result['authors'] ?? [],
                citation_count: $result['citation_count'] ?? 0,
                raw: $result,
            );
        }
    }

    public function getWorkById(string $provider, string $id): ?PaperDTO
    {
        foreach ($this->searchResults as $result) {
            if (($result['openalex_id'] ?? null) === $id) {
                return new PaperDTO(
                    openalex_id: $result['openalex_id'] ?? null,
                    s2_id: $result['s2_id'] ?? null,
                    doi: $result['doi'] ?? null,
                    title: $result['title'],
                    abstract: $result['abstract'] ?? null,
                    year: $result['year'] ?? null,
                    venue: $result['venue'] ?? null,
                    authors: $result['authors'] ?? [],
                    citation_count: $result['citation_count'] ?? 0,
                    raw: $result,
                );
            }
        }

        return null;
    }

    /** @return iterable<array{from:string,to:string}> */
    public function getCitationEdges(array $workIds): iterable
    {
        $set = array_flip(array_map('strval', $workIds));

        foreach ($this->edges as $edge) {
            if (isset($set[$edge['from']], $set[$edge['to']])) {
                yield $edge;
            }
        }
    }
}

it('search service persists papers and exposes citation edges', function (): void {
    SavedQuery::query()->delete();
    Paper::query()->delete();
    Project::query()->delete();

    $project = Project::create(['name' => 'Search Project']);

    $gateway = new SearchGatewayFake(
        searchResults: [
            [
                'openalex_id' => 'W1',
                'title' => 'Transformer Graphs',
                'doi' => '10.1234/w1',
                'year' => 2024,
                'venue' => 'NeurIPS',
                'authors' => [['name' => 'Dr. Graph']],
                'citation_count' => 10,
            ],
            [
                'openalex_id' => 'W2',
                'title' => 'Graph Attention Networks in Arabic',
                'doi' => '10.1234/w2',
                'year' => 2023,
                'venue' => 'ICLR',
                'authors' => [['name' => 'Prof. Network']],
                'citation_count' => 5,
            ],
        ],
        edges: [
            ['from' => 'W1', 'to' => 'W2'],
            ['from' => 'W2', 'to' => 'W1'],
        ]
    );

    $service = new SearchService(
        gw: $gateway,
        papers: new EloquentPaperRepository(),
        projects: new EloquentProjectRepository()
    );

    $saved = $service->runAndStore($project->id, 'GNN Papers', ['q' => 'graph neural networks', 'limit' => 5]);

    expect($saved)->toBeInstanceOf(SavedQuery::class);
    expect($saved->total_results)->toBe(2);
    expect($project->fresh()->papers)->toHaveCount(2);
    expect(Paper::pluck('openalex_id')->all())->toContain('W1', 'W2');

    $graphService = new GraphService($gateway, new CoreGraphBuilder(), new AlgorithmsAdapter());
    $snapshot = $graphService->buildSnapshot($project->fresh());

    expect($snapshot->stats['edges'] ?? 0)->toBeGreaterThanOrEqual(2);
    expect($snapshot->stats['nodes'])->toBe(2);
});

