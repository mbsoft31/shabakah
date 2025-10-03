<?php
namespace Shabakah\Domain\Contracts;

use Shabakah\Domain\DTO\PaperDTO;

interface ScholarlyGateway {
    /** @return iterable<PaperDTO> */
    public function searchWorks(array $params): iterable;
    public function getWorkById(string $provider, string $id): ?PaperDTO;
    /** @return iterable<array{from:string,to:string}> */
    public function getCitationEdges(array $workIds): iterable;
}
