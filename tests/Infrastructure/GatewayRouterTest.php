<?php

use Scholarly\Factory\AdapterFactory;
use Scholarly\Contracts\Paginator;
use Scholarly\Contracts\Query;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Shabakah\Domain\DTO\PaperDTO;
use Shabakah\Infrastructure\Scholarly\GatewayRouter;
use Shabakah\Tests\Support\Fakes\FakeScholarlyDataSource;

function makeFactoryWithAdapters(array $adapters): AdapterFactory
{
    $factory = AdapterFactory::make([
        'default' => 'openalex',
        'http' => [
            'user_agent' => 'PestTest/1.0',
            'timeout' => 1,
        ],
        'cache' => [
            'store' => null,
        ],
        'providers' => [
            'openalex' => [],
            's2' => ['api_key' => 'token'],
            'crossref' => [],
        ],
    ]);

    $ref = new ReflectionClass(AdapterFactory::class);
    $prop = $ref->getProperty('adapters');
    $prop->setAccessible(true);
    $prop->setValue($factory, $adapters);

    return $factory;
}

class CountingScholarlyDataSource extends FakeScholarlyDataSource
{
    public int $searchCalls = 0;

    public function __construct(array $searchWorks = [])
    {
        parent::__construct(searchWorks: $searchWorks);
    }

    public function searchWorks(Query $query): Paginator
    {
        $this->searchCalls++;

        return parent::searchWorks($query);
    }
}

class FlakyScholarlyDataSource extends FakeScholarlyDataSource
{
    public int $searchCalls = 0;

    public function __construct(private int $failures, array $searchWorks = [])
    {
        parent::__construct(searchWorks: $searchWorks);
    }

    public function searchWorks(Query $query): Paginator
    {
        $this->searchCalls++;

        if ($this->failures > 0) {
            $this->failures--;

            throw new \RuntimeException('temporary provider failure');
        }

        return parent::searchWorks($query);
    }
}

it('deduplicates cross-provider search results and normalizes metadata', function () {
    $openAlexWork1 = [
        'id' => 'https://openalex.org/W1',
        'title' => 'Vision Transformers for Graphs',
        'abstract' => 'Graph attention with transformers.',
        'year' => 2024,
        'venue' => ['name' => 'NeurIPS'],
        'external_ids' => [
            'doi' => 'HTTPS://doi.org/10.1234/ABC',
            'openalex' => 'https://openalex.org/W1',
        ],
        'counts' => ['citations' => 12],
        'authors' => [
            ['id' => 'https://openalex.org/A1', 'name' => 'Dr. Graph', 'affiliations' => ['Graph Lab']],
        ],
    ];

    $openAlexWork2 = [
        'id' => 'https://openalex.org/W2',
        'title' => 'Arabic Citation Networks',
        'abstract' => 'Arabic citation analytics.',
        'year' => 2023,
        'venue' => ['name' => 'ICLR'],
        'external_ids' => [
            'doi' => '10.5555/XYZ',
            'openalex' => 'https://openalex.org/W2',
        ],
        'counts' => ['citations' => 4],
        'authors' => [
            ['id' => 'https://openalex.org/A2', 'name' => 'Prof. Network', 'affiliations' => ['Cairo University']],
        ],
    ];

    $s2Duplicate = [
        'id' => null,
        'title' => 'Vision Transformers for Graphs',
        'abstract' => 'Graph attention with transformers.',
        'year' => 2024,
        'venue' => ['name' => 'NeurIPS'],
        'external_ids' => [
            'doi' => '10.1234/abc',
            's2' => 's2:999',
        ],
        'counts' => ['citations' => 15],
        'authors' => [
            ['id' => 's2:author', 'name' => 'Dr. Graph', 'affiliations' => ['Graph Lab']],
        ],
    ];

    $factory = makeFactoryWithAdapters([
        'openalex' => new FakeScholarlyDataSource(
            searchWorks: [$openAlexWork1, $openAlexWork2],
            batchWorks: [
                'W1' => $openAlexWork1,
                'W2' => $openAlexWork2,
            ]
        ),
        's2' => new FakeScholarlyDataSource(searchWorks: [$s2Duplicate]),
        'crossref' => new FakeScholarlyDataSource(),
    ]);

    $router = new GatewayRouter([
        'cache_ttl' => 0,
        'openalex' => ['enabled' => true],
        'semantic_scholar' => ['enabled' => true, 'api_key' => 'token'],
        'crossref' => ['enabled' => false],
    ], $factory);

    $results = iterator_to_array($router->searchWorks(['q' => 'vision', 'limit' => 5]));

    expect($results)->toHaveCount(2)
        ->and($results[0])->toBeInstanceOf(PaperDTO::class)
        ->and($results[0]->doi)->toBe('10.1234/abc')
        ->and($results[0]->openalex_id)->toBe('W1')
        ->and($results[0]->authors[0]['name'] ?? null)->toBe('Dr. Graph')
        ->and($results[1]->openalex_id)->toBe('W2');
});

it('builds citation edges using openalex references with DOI fallback', function () {
    $openAlexWork1 = [
        'id' => 'https://openalex.org/W1',
        'title' => 'Seed Paper',
        'external_ids' => [
            'doi' => '10.1111/w1',
            'openalex' => 'https://openalex.org/W1',
        ],
    ];

    $openAlexWork2 = [
        'id' => 'https://openalex.org/W2',
        'title' => 'Target Paper',
        'external_ids' => [
            'doi' => '10.2222/w2',
            'openalex' => 'https://openalex.org/W2',
        ],
    ];

    $references = [
        'W1' => [
            ['external_ids' => ['doi' => '10.2222/w2']],
            ['external_ids' => ['doi' => '10.3333/other']],
            ['id' => 'https://openalex.org/W2'],
        ],
    ];

    $factory = makeFactoryWithAdapters([
        'openalex' => new FakeScholarlyDataSource(
            searchWorks: [],
            references: $references,
            batchWorks: [
                'W1' => $openAlexWork1,
                'W2' => $openAlexWork2,
            ]
        ),
        's2' => new FakeScholarlyDataSource(),
        'crossref' => new FakeScholarlyDataSource(),
    ]);

    $router = new GatewayRouter([
        'cache_ttl' => 0,
        'openalex' => ['enabled' => true],
        'semantic_scholar' => ['enabled' => false, 'api_key' => 'token'],
        'crossref' => ['enabled' => false],
    ], $factory);

    $edges = iterator_to_array($router->getCitationEdges(['https://openalex.org/W1', 'https://openalex.org/W2']));

    expect($edges)->toHaveCount(1)
        ->and($edges[0])->toBe(['from' => 'W1', 'to' => 'W2']);
});

it('resolves provider aliases when fetching works by id', function () {
    $s2Work = [
        'id' => 's2:paper123',
        'title' => 'Semantic Scholar Paper',
        'external_ids' => [
            's2' => 's2:paper123',
            'doi' => '10.4444/s2',
        ],
        'counts' => ['citations' => 2],
    ];

    $factory = makeFactoryWithAdapters([
        'openalex' => new FakeScholarlyDataSource(),
        's2' => new FakeScholarlyDataSource(
            worksById: ['paper-123' => $s2Work]
        ),
        'crossref' => new FakeScholarlyDataSource(),
    ]);

    $router = new GatewayRouter([
        'cache_ttl' => 0,
        'openalex' => ['enabled' => true],
        'semantic_scholar' => ['enabled' => true, 'api_key' => 'key'],
        'crossref' => ['enabled' => false],
    ], $factory);

    $dto = $router->getWorkById('semantic_scholar', 'paper-123');
    $missing = $router->getWorkById('unknown', 'something');

    expect($dto)->toBeInstanceOf(PaperDTO::class)
        ->and($dto?->s2_id)->toBe('paper123')
        ->and($missing)->toBeNull();
});

it('caches search results using repository cache', function (): void {
    $adapter = new CountingScholarlyDataSource([
        [
            'id' => 'https://openalex.org/WC1',
            'title' => 'Cached Search Result',
            'external_ids' => [
                'doi' => '10.2000/cache',
                'openalex' => 'https://openalex.org/WC1',
            ],
            'counts' => ['citations' => 3],
            'authors' => [['name' => 'Cache Tester']],
        ],
    ]);

    $factory = makeFactoryWithAdapters([
        'openalex' => $adapter,
        's2' => new FakeScholarlyDataSource(),
        'crossref' => new FakeScholarlyDataSource(),
    ]);

    $cache = new Repository(new ArrayStore());
    $router = new GatewayRouter([
        'cache_ttl' => 300,
        'retry_attempts' => 1,
        'retry_delay_ms' => 0,
        'retry_jitter_ms' => 0,
        'openalex' => ['enabled' => true],
        'semantic_scholar' => ['enabled' => false],
        'crossref' => ['enabled' => false],
    ], $factory, $cache);

    iterator_to_array($router->searchWorks(['q' => 'cacheable', 'limit' => 5]));
    iterator_to_array($router->searchWorks(['q' => 'cacheable', 'limit' => 5]));

    expect($adapter->searchCalls)->toBe(1);
});

it('retries provider failures before failing search', function (): void {
    $adapter = new FlakyScholarlyDataSource(1, [
        [
            'id' => 'https://openalex.org/WF1',
            'title' => 'Retry Result',
            'external_ids' => [
                'doi' => '10.2000/retry',
                'openalex' => 'https://openalex.org/WF1',
            ],
            'counts' => ['citations' => 1],
            'authors' => [['name' => 'Retry Tester']],
        ],
    ]);

    $factory = makeFactoryWithAdapters([
        'openalex' => $adapter,
        's2' => new FakeScholarlyDataSource(),
        'crossref' => new FakeScholarlyDataSource(),
    ]);

    $router = new GatewayRouter([
        'cache_ttl' => 0,
        'retry_attempts' => 3,
        'retry_delay_ms' => 0,
        'retry_jitter_ms' => 0,
        'openalex' => ['enabled' => true],
        'semantic_scholar' => ['enabled' => false],
        'crossref' => ['enabled' => false],
    ], $factory, new Repository(new ArrayStore()));

    $results = iterator_to_array($router->searchWorks(['q' => 'retry', 'limit' => 5]));

    expect($results)->toHaveCount(1)
        ->and($adapter->searchCalls)->toBe(2);
});
