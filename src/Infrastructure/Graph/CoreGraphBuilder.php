<?php
namespace Shabakah\Infrastructure\Graph;

use Shabakah\Domain\Contracts\GraphBuilder;
use Shabakah\Domain\DTO\GraphDTO;

class CoreGraphBuilder implements GraphBuilder
{
    public function buildCitationGraph(array $edges): GraphDTO
    {
        $nodes = [];
        foreach ($edges as $e) {
            $nodes[$e['from']] = true;
            $nodes[$e['to']] = true;
        }
        return new GraphDTO(nodesCount: count($nodes), edgesCount: count($edges), nodes: array_keys($nodes), edges: $edges);
    }
}
