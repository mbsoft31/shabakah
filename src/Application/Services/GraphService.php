<?php

namespace Shabakah\Application\Services;

use Shabakah\Domain\Contracts\GraphAnalytics;
use Shabakah\Domain\Contracts\GraphBuilder;
use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\Models\Cluster;
use Shabakah\Domain\Models\GraphSnapshot;
use Shabakah\Domain\Models\Project;

class GraphService
{
    public function __construct(
        private ScholarlyGateway $gw,
        private GraphBuilder $builder,
        private GraphAnalytics $analytics
    ) {
    }

    public function buildSnapshot(Project $project, string $type = 'citation'): GraphSnapshot
    {
        $project->loadMissing('papers');
        $paperCollection = $project->getRelationValue('papers') ?? $project->papers()->get();
        $ids = $paperCollection->pluck('openalex_id')->filter()->all();
        $edges = $this->gw->getCitationEdges($ids);
        $edgeList = iterator_to_array($edges, false);

        $graph = $this->builder->buildCitationGraph($edgeList);
        $metrics = $this->analytics->computeCentralities($graph, ['algo' => 'pagerank']);
        $communityResult = $this->analytics->detectCommunities($graph, ['algo' => 'louvain']);
        $communities = $communityResult['clusters'] ?? [];
        $modularity = $communityResult['modularity'] ?? null;
        $gaps = $this->analytics->computeGapsAndTrends($graph);

        $graphNodes = array_values(array_map(static fn ($node): string => (string) $node, $graph->nodes));
        $nodeSet = array_fill_keys($graphNodes, true);

        foreach ($ids as $nodeId) {
            if ($nodeId === null || $nodeId === '') {
                continue;
            }

            $nodeId = (string) $nodeId;
            if (! isset($nodeSet[$nodeId])) {
                $graphNodes[] = $nodeId;
                $nodeSet[$nodeId] = true;
            }
        }

        $graphEdges = array_values(array_map(
            static function (array $edge): array {
                $normalized = [
                    'from' => (string) ($edge['from'] ?? ''),
                    'to' => (string) ($edge['to'] ?? ''),
                ];

                if (isset($edge['attributes']) && is_array($edge['attributes']) && $edge['attributes'] !== []) {
                    $normalized['attributes'] = $edge['attributes'];
                }

                return $normalized;
            },
            $graph->edges
        ));
        $nodeMetadata = [];
        foreach ($paperCollection as $paper) {
            $openalexId = $paper->openalex_id;
            if ($openalexId === null || $openalexId === '') {
                continue;
            }

            $nodeMetadata[(string) $openalexId] = [
                'openalex_id' => $paper->openalex_id,
                's2_id' => $paper->s2_id,
                'title' => $paper->title,
                'doi' => $paper->doi,
                'year' => $paper->year,
                'venue' => $paper->venue,
                'language' => $paper->language,
                'citation_count' => $paper->citation_count,
                'authors' => $paper->authors_json ?? [],
            ];
        }
        $stats = [
            'nodes' => $graph->nodesCount,
            'edges' => $graph->edgesCount,
            'pagerank_top' => array_slice($metrics->pagerank, 0, 20, true),
            'graph' => [
                'nodes' => $graphNodes,
                'edges' => $graphEdges,
                'metadata' => $nodeMetadata,
            ],
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
            ],
            'metrics' => [
                'pagerank' => $metrics->pagerank,
                'betweenness' => $metrics->betweenness,
                'degree' => $metrics->degree,
            ],
        ];

        if ($modularity !== null) {
            $stats['modularity'] = $modularity;
        }

        if (! empty($gaps)) {
            $stats['gaps'] = $gaps;
        }

        $analysis = [
            'centrality' => ['algo' => 'pagerank'],
            'communities' => ['algo' => 'louvain'],
            'gap_detection' => ['enabled' => true],
        ];

        $snapshot = GraphSnapshot::create([
            'project_id' => $project->id,
            'type' => $type,
            'stats' => $stats,
            'modularity_score' => $modularity,
            'analysis_params' => $analysis,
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

