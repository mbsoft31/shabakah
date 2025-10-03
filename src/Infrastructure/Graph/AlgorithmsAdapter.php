<?php
namespace Shabakah\Infrastructure\Graph;

use Mbsoft\Graph\Algorithms\Centrality\DegreeCentrality;
use Mbsoft\Graph\Algorithms\Centrality\PageRank;
use Mbsoft\Graph\Domain\Graph;
use Mbsoft\Graph\Contracts\GraphInterface;
use Shabakah\Domain\Contracts\GraphAnalytics;
use Shabakah\Domain\DTO\GraphDTO;
use Shabakah\Domain\DTO\MetricsDTO;

class AlgorithmsAdapter implements GraphAnalytics
{
    public function computeCentralities(GraphDTO $graph, array $opts = []): MetricsDTO
    {
        $graphInstance = $this->buildGraph($graph);

        $pagerank = $this->computePagerank($graphInstance, $opts['pagerank'] ?? []);
        $degree = $this->computeDegree($graphInstance, $opts['degree'] ?? []);
        $betweenness = $this->computeBetweenness($graphInstance);

        return new MetricsDTO(
            pagerank: $pagerank,
            betweenness: $betweenness,
            degree: $degree,
        );
    }

    public function detectCommunities(GraphDTO $graph, array $opts = []): array
    {
        [$adjacency, $nodeDegrees, $selfLoops, $totalWeight] = $this->buildUndirectedView($graph);

        if ($totalWeight <= 0.0) {
            $clusters = [];
            foreach ($graph->nodes as $nodeId) {
                $clusters[] = [
                    'paper_ids' => [$nodeId],
                    'metrics' => ['size' => 1, 'internal_weight' => 0.0],
                ];
            }

            return [
                'clusters' => $clusters,
                'modularity' => 0.0,
            ];
        }

        $maxPasses = (int) ($opts['max_passes'] ?? 5);
        $membership = $this->runLouvain($adjacency, $nodeDegrees, $totalWeight, $maxPasses);

        $clusters = $this->formatCommunities($membership, $adjacency);
        $modularity = $this->calculateModularity($adjacency, $nodeDegrees, $membership, $totalWeight);

        return [
            'clusters' => $clusters,
            'modularity' => $modularity,
        ];
    }

    public function computeGapsAndTrends(GraphDTO $graph, array $opts = []): array
    {
        $graphInstance = $this->buildGraph($graph);

        $pagerank = $this->computePagerank($graphInstance, $opts['pagerank'] ?? []);
        $degree = $this->computeDegree($graphInstance, ['mode' => DegreeCentrality::TOTAL_DEGREE]);
        $betweenness = $this->computeBetweenness($graphInstance);

        $limit = max(1, (int) ($opts['limit'] ?? 5));
        $lowDegreeThreshold = (float) ($opts['low_degree_threshold'] ?? 1.0);

        $bridges = array_slice($betweenness, 0, $limit, true);

        $avgRank = $pagerank !== [] ? array_sum($pagerank) / count($pagerank) : 0.0;
        $emerging = [];

        foreach ($pagerank as $node => $rank) {
            $deg = $degree[$node] ?? 0.0;

            if ($deg <= $lowDegreeThreshold && $rank >= $avgRank) {
                $emerging[$node] = [
                    'pagerank' => $rank,
                    'degree' => $deg,
                ];
            }

            if (count($emerging) >= $limit) {
                break;
            }
        }

        $isolated = [];
        foreach (array_reverse($degree, true) as $node => $deg) {
            if ($deg > 0.0) {
                continue;
            }

            $isolated[] = $node;

            if (count($isolated) >= $limit) {
                break;
            }
        }

        return [
            'bridges' => $bridges,
            'high_influence_low_degree' => $emerging,
            'isolated_nodes' => $isolated,
        ];
    }

    private function buildGraph(GraphDTO $graph): GraphInterface
    {
        $edgeList = array_map(
            static fn (array $edge): array => [
                (string) $edge['from'],
                (string) $edge['to'],
                $edge['attributes'] ?? [],
            ],
            $graph->edges
        );

        $graphInstance = Graph::fromEdgeList($edgeList, true);

        foreach ($graph->nodes as $node) {
            $graphInstance->addNode((string) $node);
        }

        return $graphInstance;
    }

    /**
     * @param array<string, mixed> $opts
     * @return array<string, float>
     */
    private function computePagerank(GraphInterface $graph, array $opts): array
    {
        $damping = isset($opts['damping']) ? (float) $opts['damping'] : 0.85;
        $maxIterations = isset($opts['max_iterations']) ? (int) $opts['max_iterations'] : 100;
        $tolerance = isset($opts['tolerance']) ? (float) $opts['tolerance'] : 1e-6;

        $pagerank = new PageRank($damping, $maxIterations, $tolerance);
        $scores = $pagerank->compute($graph);
        arsort($scores, SORT_NUMERIC);

        return $scores;
    }

    /**
     * @return array<string, float>
     */
    private function computeDegree(GraphInterface $graph, array $opts): array
    {
        $mode = $opts['mode'] ?? DegreeCentrality::TOTAL_DEGREE;
        $normalized = (bool) ($opts['normalized'] ?? false);

        $degree = new DegreeCentrality($mode, $normalized);
        $scores = $degree->compute($graph);
        arsort($scores, SORT_NUMERIC);

        return $scores;
    }

    /**
     * Brandes betweenness centrality for unweighted graphs.
     *
     * @return array<string, float>
     */
    private function computeBetweenness(GraphInterface $graph): array
    {
        $nodes = $graph->nodes();
        $scores = [];
        foreach ($nodes as $node) {
            $scores[$node] = 0.0;
        }

        foreach ($nodes as $source) {
            $stack = [];
            $predecessors = [];
            $sigma = [];
            $distance = [];

            foreach ($nodes as $node) {
                $predecessors[$node] = [];
                $sigma[$node] = 0.0;
                $distance[$node] = -1;
            }

            $sigma[$source] = 1.0;
            $distance[$source] = 0;

            $queue = new \SplQueue();
            $queue->enqueue($source);

            while (! $queue->isEmpty()) {
                $v = $queue->dequeue();
                $stack[] = $v;

                foreach ($graph->successors($v) as $w) {
                    if ($distance[$w] < 0) {
                        $queue->enqueue($w);
                        $distance[$w] = $distance[$v] + 1;
                    }

                    if ($distance[$w] === $distance[$v] + 1) {
                        $sigma[$w] += $sigma[$v];
                        $predecessors[$w][] = $v;
                    }
                }
            }

            $delta = array_fill_keys($nodes, 0.0);

            while ($stack !== []) {
                $w = array_pop($stack);

                foreach ($predecessors[$w] as $v) {
                    if ($sigma[$w] === 0.0) {
                        continue;
                    }

                    $delta[$v] += ($sigma[$v] / $sigma[$w]) * (1 + $delta[$w]);
                }

                if ($w !== $source) {
                    $scores[$w] += $delta[$w];
                }
            }
        }

        if (! $graph->isDirected()) {
            foreach ($scores as $node => $value) {
                $scores[$node] = $value / 2.0;
            }
        }

        arsort($scores, SORT_NUMERIC);

        return $scores;
    }

    /**
     * @return array{0: array<string, array<string, float>>, 1: array<string, float>, 2: array<string, float>, 3: float}
     */
    private function buildUndirectedView(GraphDTO $graph): array
    {
        $adjacency = [];
        $nodeDegrees = [];
        $selfLoops = [];

        foreach ($graph->nodes as $node) {
            $nodeId = (string) $node;
            $adjacency[$nodeId] = [];
            $nodeDegrees[$nodeId] = 0.0;
            $selfLoops[$nodeId] = 0.0;
        }

        $edgeWeights = [];

        foreach ($graph->edges as $edge) {
            $from = (string) $edge['from'];
            $to = (string) $edge['to'];
            $weight = isset($edge['weight']) ? (float) $edge['weight'] : 1.0;

            if (! isset($adjacency[$from])) {
                $adjacency[$from] = [];
                $nodeDegrees[$from] = 0.0;
                $selfLoops[$from] = 0.0;
            }

            if (! isset($adjacency[$to])) {
                $adjacency[$to] = [];
                $nodeDegrees[$to] = 0.0;
                $selfLoops[$to] = 0.0;
            }

            if ($from === $to) {
                $selfLoops[$from] += $weight;
                continue;
            }

            $adjacency[$from][$to] = ($adjacency[$from][$to] ?? 0.0) + $weight;
            $adjacency[$to][$from] = ($adjacency[$to][$from] ?? 0.0) + $weight;

            $nodeDegrees[$from] += $weight;
            $nodeDegrees[$to] += $weight;

            $key = $from < $to ? $from . '|' . $to : $to . '|' . $from;
            $edgeWeights[$key] = ($edgeWeights[$key] ?? 0.0) + $weight;
        }

        $totalWeight = array_sum($edgeWeights);

        return [$adjacency, $nodeDegrees, $selfLoops, $totalWeight];
    }

    /**
     * @return array<string, string>
     */
    private function runLouvain(array $adjacency, array $nodeDegrees, float $totalWeight, int $maxPasses): array
    {
        $membership = [];
        foreach (array_keys($adjacency) as $node) {
            $membership[$node] = $node;
        }

        $currentAdjacency = $adjacency;
        $currentDegrees = $nodeDegrees;
        $currentWeight = $totalWeight;
        $levelMapping = [];

        foreach ($membership as $node => $community) {
            $levelMapping[$node] = [$node];
        }

        for ($pass = 0; $pass < $maxPasses; $pass++) {
            [$nodeCommunity, $moved] = $this->louvainPhase($currentAdjacency, $currentDegrees, $currentWeight);

            $communityMembers = [];
            foreach ($nodeCommunity as $node => $community) {
                $communityMembers[$community] = array_merge(
                    $communityMembers[$community] ?? [],
                    $levelMapping[$node] ?? [$node]
                );
            }

            if (! $moved) {
                $finalMembership = [];
                foreach ($communityMembers as $communityId => $members) {
                    foreach ($members as $member) {
                        $finalMembership[$member] = $communityId;
                    }
                }

                return $finalMembership;
            }

            $currentAdjacency = $this->aggregateCommunities($currentAdjacency, $nodeCommunity);
            $currentDegrees = $this->computeDegrees($currentAdjacency);
            $currentWeight = $this->computeTotalWeight($currentAdjacency);
            $levelMapping = $communityMembers;
        }

        $fallbackMembership = [];
        foreach ($levelMapping as $community => $members) {
            foreach ($members as $member) {
                $fallbackMembership[$member] = $community;
            }
        }

        return $fallbackMembership ?: $membership;
    }

    /**
     * @return array{0: array<string, string>, 1: bool}
     */
    private function louvainPhase(array $adjacency, array $nodeDegrees, float $totalWeight): array
    {
        $nodeCommunity = [];
        $communityWeights = [];

        foreach ($adjacency as $node => $_) {
            $nodeCommunity[$node] = $node;
            $communityWeights[$node] = $nodeDegrees[$node] ?? 0.0;
        }

        $m2 = 2.0 * $totalWeight;
        $moved = false;
        $nodes = array_keys($adjacency);

        $changed = true;
        $iteration = 0;
        $maxIterations = 20;

        while ($changed && $iteration < $maxIterations) {
            $changed = false;
            $iteration++;

            foreach ($nodes as $node) {
                $currentCommunity = $nodeCommunity[$node];
                $nodeWeight = $nodeDegrees[$node] ?? 0.0;

                if ($nodeWeight === 0.0) {
                    continue;
                }

                $communityWeights[$currentCommunity] -= $nodeWeight;
                $neighborCommunities = [];

                foreach ($adjacency[$node] as $neighbor => $weight) {
                    $community = $nodeCommunity[$neighbor];
                    $neighborCommunities[$community] = ($neighborCommunities[$community] ?? 0.0) + $weight;
                }

                $bestCommunity = $currentCommunity;
                $bestGain = 0.0;

                foreach ($neighborCommunities as $community => $kIn) {
                    $gain = $kIn - ($communityWeights[$community] ?? 0.0) * $nodeWeight / $m2;
                    if ($gain > $bestGain + 1e-9) {
                        $bestGain = $gain;
                        $bestCommunity = $community;
                    }
                }

                $communityWeights[$bestCommunity] = ($communityWeights[$bestCommunity] ?? 0.0) + $nodeWeight;

                if ($bestCommunity !== $currentCommunity) {
                    $nodeCommunity[$node] = $bestCommunity;
                    $moved = true;
                    $changed = true;
                } else {
                    $nodeCommunity[$node] = $currentCommunity;
                }
            }
        }

        return [$nodeCommunity, $moved];
    }

    /**
     * @return array<string, array<string, float>>
     */
    private function aggregateCommunities(array $adjacency, array $membership): array
    {
        $aggregated = [];

        foreach ($membership as $node => $community) {
            $aggregated[$community] ??= [];

            foreach ($adjacency[$node] as $neighbor => $weight) {
                $targetCommunity = $membership[$neighbor];

                if ($community === $targetCommunity) {
                    continue;
                }

                $aggregated[$community][$targetCommunity] = ($aggregated[$community][$targetCommunity] ?? 0.0) + $weight;
                $aggregated[$targetCommunity][$community] = ($aggregated[$targetCommunity][$community] ?? 0.0) + $weight;
            }
        }

        foreach ($aggregated as $community => $neighbors) {
            ksort($aggregated[$community]);
        }

        ksort($aggregated);

        return $aggregated;
    }

    /**
     * @return array<string, float>
     */
    private function computeDegrees(array $adjacency): array
    {
        $degrees = [];
        foreach ($adjacency as $node => $neighbors) {
            $degrees[$node] = array_sum($neighbors);
        }

        return $degrees;
    }

    private function computeTotalWeight(array $adjacency): float
    {
        $seen = [];
        $total = 0.0;

        foreach ($adjacency as $node => $neighbors) {
            foreach ($neighbors as $neighbor => $weight) {
                $key = $node < $neighbor ? $node . '|' . $neighbor : $neighbor . '|' . $node;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $total += $weight;
            }
        }

        return $total;
    }

    /**
     * @return list<array{paper_ids: array<int|string>, metrics: array<string, float|int>}> */
    private function formatCommunities(array $membership, array $adjacency): array
    {
        $communities = [];
        foreach ($membership as $node => $community) {
            $communities[$community][] = $node;
        }

        $result = [];
        foreach ($communities as $community => $members) {
            sort($members);
            $internalWeight = $this->internalWeight($members, $adjacency);

            $result[] = [
                'paper_ids' => array_values($members),
                'metrics' => [
                    'size' => count($members),
                    'internal_weight' => $internalWeight,
                ],
            ];
        }

        usort($result, static fn ($a, $b) => $b['metrics']['size'] <=> $a['metrics']['size']);

        return $result;
    }

    private function internalWeight(array $members, array $adjacency): float
    {
        $set = array_flip($members);
        $weight = 0.0;

        foreach ($members as $node) {
            foreach ($adjacency[$node] ?? [] as $neighbor => $w) {
                if (isset($set[$neighbor])) {
                    $weight += $w;
                }
            }
        }

        return $weight / 2.0;
    }

    private function calculateModularity(array $adjacency, array $degrees, array $membership, float $totalWeight): float
    {
        if ($totalWeight <= 0.0) {
            return 0.0;
        }

        $m2 = 2.0 * $totalWeight;
        $modularity = 0.0;

        foreach ($adjacency as $node => $neighbors) {
            foreach ($neighbors as $neighbor => $weight) {
                if ($membership[$node] !== $membership[$neighbor]) {
                    continue;
                }

                $modularity += $weight - ($degrees[$node] * $degrees[$neighbor]) / $m2;
            }
        }

        return $modularity / $m2;
    }
}
