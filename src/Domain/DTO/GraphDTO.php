<?php
namespace Shabakah\Domain\DTO;

class GraphDTO {
    public function __construct(
        public int $nodesCount,
        public int $edgesCount,
        public array $nodes = [],
        public array $edges = [],
    ) {}
}
