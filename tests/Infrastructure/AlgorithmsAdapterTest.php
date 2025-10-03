<?php

use Shabakah\Domain\DTO\GraphDTO;
use Shabakah\Infrastructure\Graph\AlgorithmsAdapter;

test('computeCentralities returns sorted metrics from graph algorithms', function () {
    $adapter = new AlgorithmsAdapter();

    $graph = new GraphDTO(
        nodesCount: 3,
        edgesCount: 2,
        nodes: ['A', 'B', 'C'],
        edges: [
            ['from' => 'A', 'to' => 'B'],
            ['from' => 'B', 'to' => 'C'],
        ],
    );

    $metrics = $adapter->computeCentralities($graph);

    expect($metrics->pagerank)->not->toBeEmpty()
        ->and(array_key_first($metrics->degree))->toBe('B')
        ->and($metrics->betweenness['B'] ?? 0)->toBeGreaterThan($metrics->betweenness['A'] ?? 0);
    $sum = array_sum($metrics->pagerank);
    expect($sum)->toBeGreaterThan(0.99)
        ->and($sum)->toBeLessThan(1.01);
});

test('detectCommunities runs Louvain-style grouping and reports modularity', function () {
    $adapter = new AlgorithmsAdapter();

    $edges = [
        ['from' => 'A', 'to' => 'B'],
        ['from' => 'B', 'to' => 'A'],
        ['from' => 'A', 'to' => 'C'],
        ['from' => 'C', 'to' => 'A'],
        ['from' => 'B', 'to' => 'C'],
        ['from' => 'C', 'to' => 'B'],
        ['from' => 'D', 'to' => 'E'],
        ['from' => 'E', 'to' => 'D'],
    ];

    $graph = new GraphDTO(
        nodesCount: 5,
        edgesCount: count($edges),
        nodes: ['A', 'B', 'C', 'D', 'E'],
        edges: $edges,
    );

    $result = $adapter->detectCommunities($graph);
    $clusters = $result['clusters'];

    $signatures = [];
    foreach ($clusters as $cluster) {
        $members = $cluster['paper_ids'] ?? [];
        sort($members);
        $signatures[] = implode(',', $members);
    }

expect($signatures)->toContain('A,B,C')
    ->and($signatures)->toContain('D,E')
    ->and($result['modularity'])->toBeGreaterThan(0);
});

test('computeGapsAndTrends surfaces bridges and isolates', function () {
    $adapter = new AlgorithmsAdapter();

    $graph = new GraphDTO(
        nodesCount: 5,
        edgesCount: 5,
        nodes: ['A', 'B', 'C', 'D', 'E'],
        edges: [
            ['from' => 'A', 'to' => 'B'],
            ['from' => 'B', 'to' => 'A'],
            ['from' => 'B', 'to' => 'C'],
            ['from' => 'C', 'to' => 'B'],
            ['from' => 'C', 'to' => 'D'],
        ],
    );

    $gaps = $adapter->computeGapsAndTrends($graph, ['limit' => 3]);

    expect($gaps['bridges'])->toHaveKey('C')
        ->and($gaps['isolated_nodes'])->toContain('E')
        ->and($gaps['high_influence_low_degree'])->toBeArray();
});
