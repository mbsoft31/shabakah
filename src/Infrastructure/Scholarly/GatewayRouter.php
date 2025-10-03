<?php

namespace Shabakah\Infrastructure\Scholarly;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Scholarly\Contracts\Query;
use Scholarly\Contracts\ScholarlyDataSource;
use Scholarly\Core\Identity;
use Scholarly\Factory\AdapterFactory;
use Shabakah\Domain\Contracts\ScholarlyGateway;
use Shabakah\Domain\DTO\PaperDTO;
use Throwable;

class GatewayRouter implements ScholarlyGateway
{
    private const CACHE_PREFIX = 'shabakah:scholarly';
    private const DEFAULT_CACHE_SECONDS = 600;
    private const WORK_FIELDS = [
        'id',
        'title',
        'abstract',
        'year',
        'venue',
        'external_ids',
        'counts',
        'authors',
        'language',
        'url',
    ];

    /** @var array<string, string> */
    private const PROVIDER_ALIASES = [
        'openalex' => 'openalex',
        'semantic_scholar' => 's2',
        's2' => 's2',
        'crossref' => 'crossref',
    ];

    private AdapterFactory $factory;

    /** @var list<string> */
    private array $enabledProviders;

    private int $cacheSeconds;

    private bool $cacheAvailable;

    /** @param array<string, mixed> $config */
    public function __construct(private array $config = [], ?AdapterFactory $factory = null)
    {
        $this->cacheSeconds = $this->resolveCacheTtl($config);
        $this->enabledProviders = $this->resolveEnabledProviders($config);
        $this->factory = $factory ?? AdapterFactory::make($this->buildFactoryConfig($config));
        $this->cacheAvailable = class_exists(Cache::class);
    }

    public function searchWorks(array $params): iterable
    {
        $limit = $this->normalizeLimit($params['limit'] ?? null);
        $cacheKey = $this->cacheKey('search', $params + ['limit' => $limit]);

        $results = $this->rememberDtos($cacheKey, function () use ($params, $limit): array {
            return $this->performSearch($params, $limit);
        });

        foreach ($results as $dto) {
            yield $dto;
        }
    }

    public function getWorkById(string $provider, string $id): ?PaperDTO
    {
        $adapterName = $this->mapProviderName($provider);

        if ($adapterName === null) {
            return null;
        }

        $adapter = $this->adapter($adapterName);

        if ($adapter === null) {
            return null;
        }

        $cacheKey = $this->cacheKey('work', [$adapterName, $id]);

        return $this->rememberDto($cacheKey, function () use ($adapter, $adapterName, $id): ?PaperDTO {
            try {
                $work = $adapter->getWorkById($id);
            } catch (Throwable $e) {
                $this->report($e, 'work', $adapterName, ['id' => $id]);

                return null;
            }

            return is_array($work) ? $this->mapWorkToDto($work) : null;
        });
    }

    public function getCitationEdges(array $workIds): iterable
    {
        $normalizedIds = $this->normalizeOpenAlexIds($workIds);

        if ($normalizedIds === []) {
            return [];
        }

        $cacheKey = $this->cacheKey('citations', $normalizedIds);

        return $this->rememberEdges($cacheKey, function () use ($normalizedIds): array {
            return $this->performCitationLookup($normalizedIds);
        });
    }

    /**
     * @param array<string, mixed> $config
     */
    private function buildFactoryConfig(array $config): array
    {
        $default = $this->resolveDefaultProvider($config);

        return [
            'default' => $default,
            'http' => [
                'user_agent' => $config['user_agent'] ?? 'ShabakahScholarly/1.0',
                'timeout' => $config['timeout'] ?? 20,
            ],
            'cache' => [
                'store' => null,
            ],
            'providers' => [
                'openalex' => [
                    'mailto' => $config['openalex']['mailto'] ?? null,
                    'max_per_page' => $config['openalex']['max_per_page'] ?? 200,
                ],
                's2' => [
                    'api_key' => $config['semantic_scholar']['api_key'] ?? $config['s2']['api_key'] ?? null,
                    'max_per_page' => $config['semantic_scholar']['max_per_page'] ?? 100,
                ],
                'crossref' => [
                    'mailto' => $config['crossref']['mailto'] ?? null,
                    'max_per_page' => $config['crossref']['max_per_page'] ?? 100,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @return list<string>
     */
    private function resolveEnabledProviders(array $config): array
    {
        $providers = [];

        if ($this->isProviderEnabled($config, 'openalex')) {
            $providers[] = 'openalex';
        }

        if ($this->isProviderEnabled($config, 'semantic_scholar') && $this->hasValue($config, 'semantic_scholar', 'api_key')) {
            $providers[] = 's2';
        }

        if ($this->isProviderEnabled($config, 'crossref')) {
            $providers[] = 'crossref';
        }

        if ($providers === []) {
            $providers[] = 'openalex';
        }

        return $providers;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolveDefaultProvider(array $config): string
    {
        $providers = $this->resolveEnabledProviders($config);

        return $providers[0] ?? 'openalex';
    }

    private function resolveCacheTtl(array $config): int
    {
        $ttl = (int) ($config['cache_ttl'] ?? self::DEFAULT_CACHE_SECONDS);

        return $ttl > 0 ? $ttl : self::DEFAULT_CACHE_SECONDS;
    }

    private function isProviderEnabled(array $config, string $name): bool
    {
        $entry = $config[$name] ?? null;

        if (! is_array($entry)) {
            return true;
        }

        return array_key_exists('enabled', $entry) ? (bool) $entry['enabled'] : true;
    }

    private function hasValue(array $config, string $name, string $key): bool
    {
        $entry = $config[$name] ?? null;

        if (! is_array($entry) || ! array_key_exists($key, $entry)) {
            return false;
        }

        return trim((string) $entry[$key]) !== '';
    }

    private function normalizeLimit(mixed $limit): int
    {
        $value = is_numeric($limit) ? (int) $limit : 50;

        if ($value <= 0) {
            $value = 50;
        }

        return max(1, $value);
    }

    private function performSearch(array $params, int $limit): array
    {
        $results = [];
        $seen = [];
        $remaining = $limit;

        foreach ($this->enabledProviders as $provider) {
            if ($remaining <= 0) {
                break;
            }

            $adapter = $this->adapter($provider);

            if ($adapter === null) {
                continue;
            }

            $payload = $this->buildQueryPayload($params, min($remaining, 200));
            $query = Query::from($payload);

            try {
                foreach ($adapter->searchWorks($query) as $work) {
                    if (! is_array($work)) {
                        continue;
                    }

                    $dto = $this->mapWorkToDto($work);

                    if ($dto === null) {
                        continue;
                    }

                    if (! $this->markUnique($dto, $seen)) {
                        continue;
                    }

                    $results[] = $dto;
                    $remaining--;

                    if ($remaining <= 0) {
                        break 2;
                    }
                }
            } catch (Throwable $e) {
                $this->report($e, 'search', $provider, ['params' => $params]);
            }
        }

        return $results;
    }

    private function performCitationLookup(array $openAlexIds): array
    {
        $adapter = $this->adapter('openalex');

        if ($adapter === null) {
            return [];
        }

        $index = $this->buildWorkIndex($adapter, $openAlexIds);
        $edges = [];
        $seen = [];
        $queryPayload = Query::from([
            'limit' => 200,
            'fields' => ['id', 'external_ids'],
        ]);

        foreach ($openAlexIds as $sourceId) {
            try {
                $paginator = $adapter->listReferences($sourceId, $queryPayload);

                foreach ($paginator as $reference) {
                    if (! is_array($reference)) {
                        continue;
                    }

                    $targetId = $this->extractOpenAlexId($reference);

                    if ($targetId !== null && isset($index[$targetId])) {
                        $target = $index[$targetId];
                    } else {
                        $doi = $this->extractDoi($reference);

                        if ($doi === null || ! isset($index[$doi])) {
                            continue;
                        }

                        $target = $index[$doi];
                    }

                    $index[$sourceId] ??= $sourceId;

                    if ($target === $sourceId) {
                        continue;
                    }

                    $edgeKey = $sourceId . '>' . $target;

                    if (isset($seen[$edgeKey])) {
                        continue;
                    }

                    $seen[$edgeKey] = true;

                    $edges[] = [
                        'from' => $sourceId,
                        'to' => $target,
                    ];
                }
            } catch (Throwable $e) {
                $this->report($e, 'citations', 'openalex', ['id' => $sourceId]);
            }
        }

        return $edges;
    }

    private function adapter(string $name): ?ScholarlyDataSource
    {
        try {
            return $this->factory->adapter($name);
        } catch (Throwable $e) {
            $this->report($e, 'adapter', $name);

            return null;
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function buildQueryPayload(array $params, int $limit): array
    {
        $payload = [
            'limit' => $limit,
            'fields' => $this->resolveFields($params['fields'] ?? null),
        ];

        if (array_key_exists('q', $params)) {
            $payload['q'] = $params['q'] !== null ? (string) $params['q'] : null;
        }

        if (array_key_exists('year', $params)) {
            $payload['year'] = $params['year'] !== null ? (string) $params['year'] : null;
        }

        if (array_key_exists('cursor', $params)) {
            $payload['cursor'] = $params['cursor'] !== null ? (string) $params['cursor'] : null;
        }

        if (array_key_exists('offset', $params)) {
            $payload['offset'] = is_numeric($params['offset']) ? (int) $params['offset'] : null;
        }

        if (array_key_exists('open_access', $params)) {
            $payload['openAccess'] = $this->toBool($params['open_access']);
        }

        if (array_key_exists('openAccess', $params)) {
            $payload['openAccess'] = $this->toBool($params['openAccess']);
        }

        if (array_key_exists('min_citations', $params)) {
            $payload['minCitations'] = is_numeric($params['min_citations']) ? (int) $params['min_citations'] : null;
        }

        if (array_key_exists('max_citations', $params)) {
            $payload['maxCitations'] = is_numeric($params['max_citations']) ? (int) $params['max_citations'] : null;
        }

        if (array_key_exists('venue_ids', $params)) {
            $payload['venueIds'] = is_array($params['venue_ids']) ? array_values($params['venue_ids']) : [(string) $params['venue_ids']];
        }

        $knownKeys = [
            'q',
            'year',
            'limit',
            'cursor',
            'offset',
            'open_access',
            'openAccess',
            'min_citations',
            'max_citations',
            'venue_ids',
            'fields',
        ];

        $raw = array_diff_key($params, array_flip($knownKeys));

        if ($raw !== []) {
            $payload['raw'] = $raw;
        }

        return $payload;
    }

    private function resolveFields(mixed $fields): array
    {
        if (is_array($fields) && $fields !== []) {
            $clean = [];

            foreach ($fields as $field) {
                $field = trim((string) $field);

                if ($field !== '') {
                    $clean[] = strtolower($field);
                }
            }

            if ($clean !== []) {
                return array_values(array_unique(array_merge($clean, ['external_ids', 'counts'])));
            }
        }

        return self::WORK_FIELDS;
    }

    private function mapWorkToDto(array $work): ?PaperDTO
    {
        $title = isset($work['title']) ? trim((string) $work['title']) : null;

        if ($title === null || $title === '') {
            return null;
        }

        $openAlexId = $this->extractOpenAlexId($work);
        $s2Id = $this->stripProviderId($this->extractExternalId($work, 's2'), 's2');
        $doi = $this->extractDoi($work);
        $abstract = isset($work['abstract']) ? (string) $work['abstract'] : null;
        $year = isset($work['year']) && is_numeric($work['year']) ? (int) $work['year'] : null;
        $venue = $this->extractVenueName($work['venue'] ?? null);
        $authors = $this->normalizeAuthors($work['authors'] ?? []);
        $citationCount = $this->extractCitationCount($work['counts'] ?? null);

        return new PaperDTO(
            openalex_id: $openAlexId,
            s2_id: $s2Id,
            doi: $doi,
            title: $title,
            abstract: $abstract,
            year: $year,
            venue: $venue,
            authors: $authors,
            citation_count: $citationCount,
            raw: $work,
        );
    }

    private function extractVenueName(mixed $venue): ?string
    {
        if (is_array($venue)) {
            $name = $venue['name'] ?? $venue['display_name'] ?? null;

            return $name !== null ? trim((string) $name) ?: null : null;
        }

        if (is_string($venue)) {
            $venue = trim($venue);

            return $venue !== '' ? $venue : null;
        }

        return null;
    }

    private function normalizeAuthors(mixed $authors): array
    {
        if (! is_array($authors)) {
            return [];
        }

        $normalized = [];

        foreach ($authors as $author) {
            if (! is_array($author)) {
                continue;
            }

            $entry = [];

            if (isset($author['id'])) {
                $entry['id'] = $this->stripProviderId((string) $author['id'], 'openalex') ?? (string) $author['id'];
            }

            if (isset($author['name'])) {
                $entry['name'] = (string) $author['name'];
            }

            if (isset($author['orcid'])) {
                $entry['orcid'] = $author['orcid'];
            }

            if (isset($author['affiliations']) && is_array($author['affiliations'])) {
                $entry['affiliations'] = array_values($author['affiliations']);
            }

            if ($entry !== []) {
                $normalized[] = $entry;
            }
        }

        return $normalized;
    }

    private function extractCitationCount(mixed $counts): int
    {
        if (! is_array($counts)) {
            return 0;
        }

        $citations = $counts['citations'] ?? $counts['cited_by'] ?? null;

        return is_numeric($citations) ? max(0, (int) $citations) : 0;
    }

    private function extractOpenAlexId(array $work): ?string
    {
        $candidates = [
            $work['id'] ?? null,
            $this->extractExternalId($work, 'openalex'),
        ];

        foreach ($candidates as $candidate) {
            $id = $this->stripProviderId($candidate, 'openalex');

            if ($id !== null) {
                return $id;
            }
        }

        return null;
    }

    private function extractDoi(array $work): ?string
    {
        $doi = $this->extractExternalId($work, 'doi');

        return $doi !== null ? Identity::normalizeDoi($doi) : null;
    }

    private function extractExternalId(array $work, string $key): ?string
    {
        $ids = $work['external_ids'] ?? $work['externalIds'] ?? null;

        if (! is_array($ids) || ! array_key_exists($key, $ids)) {
            return null;
        }

        $value = $ids[$key];

        return is_string($value) ? $value : null;
    }

    private function stripProviderId(mixed $value, string $provider): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if ($provider === 'openalex') {
            if (str_starts_with($value, 'https://openalex.org/')) {
                $value = substr($value, strlen('https://openalex.org/'));
            }
        }

        if (str_contains($value, ':')) {
            $parsed = Identity::parseNs($value);

            if ($parsed['provider'] !== '' && $parsed['provider'] !== $provider) {
                return null;
            }

            $value = $parsed['id'];
        }

        return $value !== '' ? $value : null;
    }

    /**
     * @param array<int, string> $workIds
     * @return array<int, string>
     */
    private function normalizeOpenAlexIds(array $workIds): array
    {
        $normalized = [];

        foreach ($workIds as $id) {
            $clean = $this->stripProviderId($id, 'openalex');

            if ($clean !== null) {
                $normalized[] = $clean;
            }
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized, SORT_STRING);

        return $normalized;
    }

    /**
     * @return array<string, string>
     */
    private function buildWorkIndex(ScholarlyDataSource $adapter, array $ids): array
    {
        $index = [];

        try {
            $query = Query::from([
                'limit' => 200,
                'fields' => ['id', 'external_ids'],
            ]);

            foreach ($adapter->batchWorksByIds($ids, $query) as $work) {
                if (! is_array($work)) {
                    continue;
                }

                $openAlexId = $this->extractOpenAlexId($work);

                if ($openAlexId === null) {
                    continue;
                }

                $index[$openAlexId] = $openAlexId;

                $doi = $this->extractDoi($work);

                if ($doi !== null) {
                    $index[$doi] = $openAlexId;
                }
            }
        } catch (Throwable $e) {
            $this->report($e, 'batch', 'openalex', ['ids' => $ids]);
        }

        foreach ($ids as $id) {
            $index[$id] ??= $id;
        }

        return $index;
    }

    private function markUnique(PaperDTO $dto, array &$seen): bool
    {
        $keys = [];

        if ($dto->doi) {
            $keys[] = 'doi:' . $dto->doi;
        }

        if ($dto->openalex_id) {
            $keys[] = 'openalex:' . $dto->openalex_id;
        }

        if ($dto->s2_id) {
            $keys[] = 's2:' . $dto->s2_id;
        }

        if ($keys === []) {
            $keys[] = 'hash:' . sha1(mb_strtolower($dto->title) . '|' . ($dto->year ?? ''));
        }

        foreach ($keys as $key) {
            if (isset($seen[$key])) {
                return false;
            }
        }

        foreach ($keys as $key) {
            $seen[$key] = true;
        }

        return true;
    }

    private function rememberDto(string $key, callable $callback): ?PaperDTO
    {
        $items = $this->rememberDtos($key, function () use ($callback): array {
            $dto = $callback();

            return $dto ? [$dto] : [];
        });

        return $items[0] ?? null;
    }

    /**
     * @param callable():array<int, PaperDTO> $callback
     * @return array<int, PaperDTO>
     */
    private function rememberDtos(string $key, callable $callback): array
    {
        if (! $this->cacheAvailable || $this->cacheSeconds <= 0) {
            return $callback();
        }

        try {
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $this->hydratePaperCollection($cached);
            }

            $result = $callback();
            Cache::put($key, $this->serializePaperCollection($result), $this->cacheSeconds);

            return $result;
        } catch (Throwable $e) {
            $this->report($e, 'cache', 'rememberDtos', ['key' => $key]);

            return $callback();
        }
    }

    /**
     * @param callable():array<int, array{from:string,to:string}> $callback
     * @return array<int, array{from:string,to:string}>
     */
    private function rememberEdges(string $key, callable $callback): array
    {
        if (! $this->cacheAvailable || $this->cacheSeconds <= 0) {
            return $callback();
        }

        try {
            $cached = Cache::get($key);

            if (is_array($cached)) {
                return $cached;
            }

            $result = $callback();
            Cache::put($key, $result, $this->cacheSeconds);

            return $result;
        } catch (Throwable $e) {
            $this->report($e, 'cache', 'rememberEdges', ['key' => $key]);

            return $callback();
        }
    }

    private function cacheKey(string $prefix, mixed $payload): string
    {
        $encoded = is_array($payload) ? serialize($payload) : (string) $payload;

        return sprintf('%s:%s:%s', self::CACHE_PREFIX, $prefix, sha1($encoded));
    }

    /**
     * @param array<int, array<string, mixed>> $collection
     * @return array<int, PaperDTO>
     */
    private function hydratePaperCollection(array $collection): array
    {
        $dtos = [];

        foreach ($collection as $item) {
            if (! is_array($item)) {
                continue;
            }

            $dtos[] = $this->hydratePaperDto($item);
        }

        return $dtos;
    }

    private function hydratePaperDto(array $payload): PaperDTO
    {
        return new PaperDTO(
            openalex_id: $payload['openalex_id'] ?? null,
            s2_id: $payload['s2_id'] ?? null,
            doi: $payload['doi'] ?? null,
            title: (string) ($payload['title'] ?? ''),
            abstract: $payload['abstract'] ?? null,
            year: isset($payload['year']) ? (int) $payload['year'] : null,
            venue: $payload['venue'] ?? null,
            authors: $payload['authors'] ?? [],
            citation_count: isset($payload['citation_count']) ? (int) $payload['citation_count'] : 0,
            raw: $payload['raw'] ?? [],
        );
    }

    /**
     * @param array<int, PaperDTO> $collection
     * @return array<int, array<string, mixed>>
     */
    private function serializePaperCollection(array $collection): array
    {
        $payload = [];

        foreach ($collection as $dto) {
            if (! $dto instanceof PaperDTO) {
                continue;
            }

            $payload[] = [
                'openalex_id' => $dto->openalex_id,
                's2_id' => $dto->s2_id,
                'doi' => $dto->doi,
                'title' => $dto->title,
                'abstract' => $dto->abstract,
                'year' => $dto->year,
                'venue' => $dto->venue,
                'authors' => $dto->authors,
                'citation_count' => $dto->citation_count,
                'raw' => $dto->raw,
            ];
        }

        return $payload;
    }

    private function toBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            $value = strtolower(trim($value));

            if ($value === 'true' || $value === '1') {
                return true;
            }

            if ($value === 'false' || $value === '0') {
                return false;
            }
        }

        if (is_numeric($value)) {
            return (int) $value !== 0;
        }

        return null;
    }

    private function mapProviderName(string $provider): ?string
    {
        $provider = strtolower(trim($provider));

        return self::PROVIDER_ALIASES[$provider] ?? null;
    }

    private function report(Throwable $e, string $operation, string $provider, array $context = []): void
    {
        $context = array_merge($context, [
            'operation' => $operation,
            'provider' => $provider,
            'exception' => get_class($e),
            'message' => $e->getMessage(),
        ]);

        try {
            Log::warning('[Shabakah] Scholarly provider error', $context);
        } catch (Throwable) {
            // swallow logging issues for embedded usage
        }
    }
}
