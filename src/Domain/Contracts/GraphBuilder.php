<?php
namespace Shabakah\Domain\Contracts;

use Shabakah\Domain\DTO\GraphDTO;

interface GraphBuilder {
    public function buildCitationGraph(array $edges): GraphDTO;
}
