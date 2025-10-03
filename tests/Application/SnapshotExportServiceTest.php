<?php

use Shabakah\Application\Exports\SnapshotExportService;
use Shabakah\Domain\Models\Cluster;
use Shabakah\Domain\Models\GraphSnapshot;
use Shabakah\Domain\Models\Project;
use Shabakah\Domain\Models\Summary;

if (! SHABAKAH_TESTS_DB_AVAILABLE) {
    test('snapshot export tests require sqlite', function (): void {
        $this->markTestSkipped('SQLite PDO extension not available in test runtime.');
    });

    return;
}

afterEach(function (): void {
    Summary::query()->delete();
    Cluster::query()->delete();
    GraphSnapshot::query()->delete();
    Project::query()->delete();
});

function buildSampleSnapshot(): GraphSnapshot
{
    Summary::query()->delete();
    Cluster::query()->delete();
    GraphSnapshot::query()->delete();
    Project::query()->delete();

    $project = Project::create(['name' => 'Export Project']);

    $graphMetadata = [
        'EXP1' => [
            'openalex_id' => 'EXP1',
            'title' => 'Export Paper 1',
            'doi' => '10.2000/exp1',
            'year' => 2024,
            'venue' => 'Test Venue',
            'language' => 'en',
            'citation_count' => 5,
            'authors' => [['name' => 'Author EXP1']],
        ],
        'EXP2' => [
            'openalex_id' => 'EXP2',
            'title' => 'Export Paper 2',
            'doi' => '10.2000/exp2',
            'year' => 2023,
            'venue' => 'Test Venue',
            'language' => 'en',
            'citation_count' => 3,
            'authors' => [['name' => 'Author EXP2']],
        ],
        'EXP3' => [
            'openalex_id' => 'EXP3',
            'title' => 'Export Paper 3',
            'doi' => '10.2000/exp3',
            'year' => 2022,
            'venue' => 'Test Venue',
            'language' => 'en',
            'citation_count' => 2,
            'authors' => [['name' => 'Author EXP3']],
        ],
    ];

    $graphData = [
        'nodes' => array_keys($graphMetadata),
        'edges' => [
            ['from' => 'EXP1', 'to' => 'EXP2'],
            ['from' => 'EXP2', 'to' => 'EXP3'],
            ['from' => 'EXP3', 'to' => 'EXP1'],
        ],
        'metadata' => $graphMetadata,
    ];

    $metrics = [
        'pagerank' => ['EXP1' => 0.4, 'EXP2' => 0.35, 'EXP3' => 0.25],
        'betweenness' => ['EXP1' => 0.2, 'EXP2' => 0.15, 'EXP3' => 0.1],
        'degree' => ['EXP1' => 2, 'EXP2' => 2, 'EXP3' => 2],
    ];

    $stats = [
        'nodes' => count($graphMetadata),
        'edges' => count($graphData['edges']),
        'pagerank_top' => array_slice($metrics['pagerank'], 0, 2, true),
        'graph' => $graphData,
        'project' => [
            'id' => $project->id,
            'name' => $project->name,
        ],
        'metrics' => $metrics,
        'gaps' => [
            'bridges' => ['EXP2' => 0.5],
            'high_influence_low_degree' => [],
            'isolated_nodes' => [],
        ],
    ];

    $snapshot = GraphSnapshot::create([
        'project_id' => $project->id,
        'type' => 'citation',
        'stats' => $stats,
        'modularity_score' => 0.42,
        'analysis_params' => [
            'centrality' => ['algo' => 'pagerank'],
            'communities' => ['algo' => 'louvain'],
        ],
    ]);

    $clusterA = Cluster::create([
        'graph_snapshot_id' => $snapshot->id,
        'cluster_index' => 0,
        'paper_ids' => ['EXP1', 'EXP2'],
        'metrics' => ['size' => 2],
    ]);

    Cluster::create([
        'graph_snapshot_id' => $snapshot->id,
        'cluster_index' => 1,
        'paper_ids' => ['EXP3'],
        'metrics' => ['size' => 1],
    ]);

    Summary::create([
        'summarizable_type' => Cluster::class,
        'summarizable_id' => $clusterA->id,
        'lang' => 'en',
        'title' => 'Cluster Label',
        'summary' => null,
        'meta' => ['source' => 'test'],
    ]);

    return $snapshot->fresh(['clusters']);
}

it('generates graphml and gexf exports with node metadata', function (): void {
    $snapshot = buildSampleSnapshot();
    $exporter = new SnapshotExportService();

    $graphml = $exporter->generate($snapshot, 'graphml');
    expect($graphml->format)->toBe('graphml')
        ->and($graphml->contents)->toContain('<graphml')
        ->and($graphml->contents)->toContain('Export Paper 1');

    $gexf = $exporter->generate($snapshot, 'gexf');
    expect($gexf->format)->toBe('gexf')
        ->and($gexf->contents)->toContain('<gexf')
        ->and($gexf->contents)->toContain('Export Paper 2');
});

it('renders cytoscape json shape with clusters and analysis metadata', function (): void {
    $snapshot = buildSampleSnapshot();
    $exporter = new SnapshotExportService();

    $artifact = $exporter->generate($snapshot, 'cytoscape');
    $json = json_decode($artifact->contents, true);
    expect($artifact->format)->toBe('cytoscape')
        ->and($json['project']['name'])->toBe('Export Project')
        ->and($json['snapshot']['modularity'])->toBe(0.42)
        ->and($json['elements']['nodes'])->toHaveCount(3)
        ->and($json['clusters'][0]['labels']['en'] ?? null)->toBe('Cluster Label');
});

it('creates csv archive with papers, edges, and clusters sheets', function (): void {
    $snapshot = buildSampleSnapshot();
    $exporter = new SnapshotExportService();

    $artifact = $exporter->generate($snapshot, 'csv');

    $temp = tempnam(sys_get_temp_dir(), 'shabakah_zip_');
    file_put_contents($temp, $artifact->contents);

    $zip = new ZipArchive();
    $open = $zip->open($temp);
    expect($open)->toBeTrue();

    $papers = $zip->getFromName('papers.csv');
    $edges = $zip->getFromName('edges.csv');
    $clusters = $zip->getFromName('clusters.csv');
    $zip->close();
    @unlink($temp);

    expect($papers)->toContain('Export Paper 1')
        ->and($edges)->toContain('EXP2')
        ->and($clusters)->toContain('Cluster Label');
});

it('produces bibtex entries for snapshot papers', function (): void {
    $snapshot = buildSampleSnapshot();
    $exporter = new SnapshotExportService();

    $artifact = $exporter->generate($snapshot, 'bibtex');

    expect($artifact->format)->toBe('bibtex')
        ->and($artifact->contents)->toContain('@article')
        ->and($artifact->contents)->toContain('Export Paper 3');
});
