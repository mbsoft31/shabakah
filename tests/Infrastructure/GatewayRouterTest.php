<?php

use Scholarly\Factory\AdapterFactory;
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

    expect($results)->toHaveCount(2);
    expect($results[0])->toBeInstanceOf(PaperDTO::class);
    expect($results[0]->doi)->toBe('10.1234/abc');
    expect($results[0]->openalex_id)->toBe('W1');
    expect($results[0]->authors[0]['name'] ?? null)->toBe('Dr. Graph');
    expect($results[1]->openalex_id)->toBe('W2');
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

    expect($edges)->toHaveCount(1);
    expect($edges[0])->toBe(['from' => 'W1', 'to' => 'W2']);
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

    expect($dto)->toBeInstanceOf(PaperDTO::class);
    expect($dto?->s2_id)->toBe('paper123');
    expect($missing)->toBeNull();
});
