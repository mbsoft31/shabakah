<?php
namespace Shabakah\Infrastructure\Graph;

use Shabakah\Domain\Contracts\GraphAnalytics;
use Shabakah\Domain\DTO\GraphDTO;
use Shabakah\Domain\DTO\MetricsDTO;

class AlgorithmsAdapter implements GraphAnalytics
{
    public function computeCentralities(GraphDTO $graph, array $opts = []): MetricsDTO
    {
        // TODO: delegate to mbsoft/graph-algorithms
        return new MetricsDTO(pagerank: [], betweenness: [], degree: []);
    }

    public function detectCommunities(GraphDTO $graph, array $opts = []): array
    {
        // TODO: run Louvain/Leiden
        return [];
    }

    public function computeGapsAndTrends(GraphDTO $graph, array $opts = []): array
    {
        // TODO: implement gap/trend analytics
        return [];
    }
}
