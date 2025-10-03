<?php
namespace Shabakah\Domain\DTO;

class MetricsDTO {
    public function __construct(
        public array $pagerank = [],
        public array $betweenness = [],
        public array $degree = [],
    ) {}
}
