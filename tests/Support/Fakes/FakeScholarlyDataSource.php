<?php

namespace Shabakah\Tests\Support\Fakes;

use Scholarly\Contracts\Paginator;
use Scholarly\Contracts\Query;
use Scholarly\Contracts\ScholarlyDataSource;

class FakeScholarlyDataSource implements ScholarlyDataSource
{
    /** @param list<array<string, mixed>> $searchWorks */
    public function __construct(
        private array $searchWorks = [],
        private array $worksById = [],
        private array $references = [],
        private array $batchWorks = []
    ) {
    }

    public function searchWorks(Query $query): Paginator
    {
        $limit = $query->limit ?? 25;
        $items = array_slice($this->searchWorks, 0, $limit);

        return new FakePaginator($items);
    }

    public function getWorkById(string $id): ?array
    {
        return $this->worksById[$id] ?? null;
    }

    public function getWorkByDoi(string $doi): ?array
    {
        return null;
    }

    public function getWorkByArxiv(string $arxivId): ?array
    {
        return null;
    }

    public function getWorkByPubmed(string $pmid): ?array
    {
        return null;
    }

    public function listCitations(string $id, Query $query): Paginator
    {
        return new FakePaginator([]);
    }

    public function listReferences(string $id, Query $query): Paginator
    {
        $items = $this->references[$id] ?? [];

        return new FakePaginator($items);
    }

    public function batchWorksByIds(iterable $ids, Query $query): iterable
    {
        foreach ($ids as $id) {
            if (isset($this->batchWorks[$id])) {
                yield $this->batchWorks[$id];
            }
        }
    }

    public function searchAuthors(Query $query): Paginator
    {
        return new FakePaginator([]);
    }

    public function getAuthorById(string $id): ?array
    {
        return null;
    }

    public function getAuthorByOrcid(string $orcid): ?array
    {
        return null;
    }

    public function batchAuthorsByIds(iterable $ids, Query $query): iterable
    {
        return [];
    }

    public function health(): bool
    {
        return true;
    }

    public function rateLimitState(): array
    {
        return [];
    }
}
