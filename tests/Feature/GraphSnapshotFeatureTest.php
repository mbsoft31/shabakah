<?php

use Illuminate\Support\Carbon;
use Shabakah\Application\Services\GraphService;
use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\DTO\PaperDTO;
use Shabakah\Domain\Models\Cluster;
use Shabakah\Domain\Models\GraphSnapshot;
use Shabakah\Domain\Models\Paper;
use Shabakah\Domain\Models\Project;
use Shabakah\Infrastructure\Graph\AlgorithmsAdapter;
use Shabakah\Infrastructure\Graph\CoreGraphBuilder;

if (! SHABAKAH_TESTS_DB_AVAILABLE) {
    test('graph snapshot feature tests require sqlite', function (): void {
        $this->markTestSkipped('SQLite PDO extension not available in test runtime.');
    });

    return;
}

class GatewaySnapshotFake implements ScholarlyGateway
{
    /** @param array<int, array{from: string, to: string}> $edges */
    public function __construct(private array $edges)
    {
    }

    public function searchWorks(array $params): iterable
    {
        return [];
    }

    public function getWorkById(string $provider, string $id): ?PaperDTO
    {
        return null;
    }

    public function getCitationEdges(array $workIds): iterable
    {
        $set = array_flip($workIds);

        foreach ($this->edges as $edge) {
            if (isset($set[$edge['from']], $set[$edge['to']])) {
                yield $edge;
            }
        }
    }
}

test('graph snapshot pipeline persists metrics, clusters, and insights', function (): void {
    $project = Project::create(['name' => 'Graph Project']);

    $papers = collect([
        ['id' => 'W1', 'title' => 'Paper 1'],
        ['id' => 'W2', 'title' => 'Paper 2'],
        ['id' => 'W3', 'title' => 'Paper 3'],
        ['id' => 'W4', 'title' => 'Paper 4'],
        ['id' => 'W5', 'title' => 'Paper 5'],
    ])->map(function (array $payload): Paper {
        return Paper::create([
            'openalex_id' => $payload['id'],
            'title' => $payload['title'],
        ]);
    });

    $papers->each(function (Paper $paper) use ($project): void {
        $project->papers()->attach($paper->id, ['added_at' => Carbon::now()]);
    });

    $edges = [
        ['from' => 'W1', 'to' => 'W2'],
        ['from' => 'W2', 'to' => 'W1'],
        ['from' => 'W2', 'to' => 'W3'],
        ['from' => 'W3', 'to' => 'W2'],
        ['from' => 'W3', 'to' => 'W1'],
        ['from' => 'W4', 'to' => 'W5'],
        ['from' => 'W5', 'to' => 'W4'],
    ];

    $gateway = new GatewaySnapshotFake($edges);
    $service = new GraphService($gateway, new CoreGraphBuilder(), new AlgorithmsAdapter());

    $snapshot = $service->buildSnapshot($project);
    $snapshot->refresh();

    expect(GraphSnapshot::count())->toBe(1)
        ->and($snapshot->modularity_score)->not->toBeNull();

    $stats = $snapshot->stats;
    expect($stats['nodes'])->toBe(5)
        ->and($stats['edges'])->toBe(count($edges))
        ->and($stats['pagerank_top'])->not->toBeEmpty()
        ->and($stats['gaps'])->toBeArray()
        ->and($stats['gaps']['bridges'])->not->toBeEmpty();

    $clusters = Cluster::where('graph_snapshot_id', $snapshot->id)
        ->orderBy('cluster_index')
        ->get();

    expect($clusters)->toHaveCount(2)
        ->and($clusters[0]->paper_ids)->toEqual(['W1', 'W2', 'W3'])
        ->and($clusters[1]->paper_ids)->toEqual(['W4', 'W5']);
});
