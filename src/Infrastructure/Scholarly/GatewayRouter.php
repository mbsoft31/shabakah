<?php
namespace Shabakah\Infrastructure\Scholarly;

use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\DTO\PaperDTO;

class GatewayRouter implements ScholarlyGateway
{
    public function __construct(private array $config = []) {}

    public function searchWorks(array $params): iterable
    {
        // TODO: Wire to mbsoft31/scholarly-providers gateway here.
        // For now, return empty iterable.
        return [];
    }

    public function getWorkById(string $provider, string $id): ?PaperDTO
    {
        return null;
    }

    public function getCitationEdges(array $workIds): iterable
    {
        // TODO: call providers to fetch citation relations
        return [];
    }
}
