<?php
namespace Shabakah\Domain\Contracts;

use Shabakah\Domain\DTO\GraphDTO;
use Shabakah\Domain\DTO\MetricsDTO;

interface GraphAnalytics {
    public function computeCentralities(GraphDTO $graph, array $opts = []): MetricsDTO;
    /** @return array<int,array> */
    public function detectCommunities(GraphDTO $graph, array $opts = []): array;
    public function computeGapsAndTrends(GraphDTO $graph, array $opts = []): array;
}
