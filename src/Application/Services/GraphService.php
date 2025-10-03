<?php
namespace Shabakah\Application\Services;

use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\Contracts\GraphBuilder;
use Shabakah\Domain\Contracts\GraphAnalytics;
use Shabakah\Domain\Models\Project;
use Shabakah\Domain\Models\GraphSnapshot;
use Shabakah\Domain\Models\Cluster;
use Shabakah\Domain\DTO\GraphDTO;

class GraphService
{
    public function __construct(
        private ScholarlyGateway $gw,
        private GraphBuilder $builder,
        private GraphAnalytics $analytics
    ){}

    public function buildSnapshot(Project $project, string $type = 'citation'): GraphSnapshot
    {
        $ids = $project->papers()->pluck('openalex_id')->filter()->all();
        $edges = $this->gw->getCitationEdges($ids);

        $graph = $this->builder->buildCitationGraph(iterator_to_array($edges));
        $metrics = $this->analytics->computeCentralities($graph, ['algo' => 'pagerank']);
        $communityResult = $this->analytics->detectCommunities($graph, ['algo' => 'louvain']);
        $communities = $communityResult['clusters'] ?? [];
        $modularity = $communityResult['modularity'] ?? null;
        $gaps = $this->analytics->computeGapsAndTrends($graph);

        $stats = [
            'nodes' => $graph->nodesCount,
            'edges' => $graph->edgesCount,
            'pagerank_top' => array_slice($metrics->pagerank, 0, 20, true),
        ];

        if ($modularity !== null) {
            $stats['modularity'] = $modularity;
        }

        if (! empty($gaps)) {
            $stats['gaps'] = $gaps;
        }

        $snapshot = GraphSnapshot::create([
            'project_id' => $project->id,
            'type' => $type,
            'stats' => $stats,
            'modularity_score' => $modularity,
        ]);

        foreach ($communities as $i => $cluster) {
            Cluster::create([
                'graph_snapshot_id' => $snapshot->id,
                'cluster_index' => $i,
                'paper_ids' => $cluster['paper_ids'] ?? [],
                'metrics' => $cluster['metrics'] ?? [],
            ]);
        }

        return $snapshot;
    }
}
