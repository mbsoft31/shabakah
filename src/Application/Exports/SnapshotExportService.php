<?php

namespace Shabakah\Application\Exports;

use DOMDocument;
use DOMElement;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use RuntimeException;
use Shabakah\Domain\Models\Cluster;
use Shabakah\Domain\Models\GraphSnapshot;
use Shabakah\Domain\Models\Summary;
use ZipArchive;

class SnapshotExportService
{
    public function generate(GraphSnapshot $snapshot, string $format): ExportArtifact
    {
        $normalizedFormat = strtolower(trim($format));

        if ($normalizedFormat === 'json') {
            $normalizedFormat = 'cytoscape';
        } elseif ($normalizedFormat === 'bib') {
            $normalizedFormat = 'bibtex';
        }

        $data = $this->prepareData($snapshot);

        return match ($normalizedFormat) {
            'graphml' => $this->buildGraphml($snapshot, $data),
            'gexf' => $this->buildGexf($snapshot, $data),
            'cytoscape' => $this->buildCytoscapeJson($snapshot, $data),
            'csv' => $this->buildCsvArchive($snapshot, $data),
            'bibtex' => $this->buildBibtex($snapshot, $data),
            default => throw new InvalidArgumentException("Unsupported export format: {$format}"),
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildGraphml(GraphSnapshot $snapshot, array $data): ExportArtifact
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $graphml = $dom->createElementNS('http://graphml.graphdrawing.org/xmlns', 'graphml');
        $graphml->setAttributeNS(
            'http://www.w3.org/2001/XMLSchema-instance',
            'xsi:schemaLocation',
            'http://graphml.graphdrawing.org/xmlns http://graphml.graphdrawing.org/xmlns/1.0/graphml.xsd'
        );
        $dom->appendChild($graphml);

        $keys = [
            ['id' => 'd0', 'for' => 'node', 'name' => 'label', 'type' => 'string'],
            ['id' => 'd1', 'for' => 'node', 'name' => 'cluster_index', 'type' => 'int'],
            ['id' => 'd2', 'for' => 'node', 'name' => 'doi', 'type' => 'string'],
            ['id' => 'd3', 'for' => 'node', 'name' => 'year', 'type' => 'string'],
            ['id' => 'd4', 'for' => 'node', 'name' => 'pagerank', 'type' => 'double'],
            ['id' => 'd5', 'for' => 'node', 'name' => 'betweenness', 'type' => 'double'],
            ['id' => 'd6', 'for' => 'node', 'name' => 'degree', 'type' => 'double'],
        ];

        foreach ($keys as $definition) {
            $key = $dom->createElement('key');
            $key->setAttribute('id', $definition['id']);
            $key->setAttribute('for', $definition['for']);
            $key->setAttribute('attr.name', $definition['name']);
            $key->setAttribute('attr.type', $definition['type']);
            $graphml->appendChild($key);
        }

        $graphElement = $dom->createElement('graph');
        $graphElement->setAttribute('id', 'graph-' . $snapshot->id);
        $graphElement->setAttribute('edgedefault', 'directed');
        $graphml->appendChild($graphElement);

        foreach ($data['nodes'] as $node) {
            $nodeElement = $dom->createElement('node');
            $nodeElement->setAttribute('id', (string) $node['id']);
            $graphElement->appendChild($nodeElement);

            $this->appendDataElement($dom, $nodeElement, 'd0', $node['label']);
            $this->appendDataElement($dom, $nodeElement, 'd1', $node['cluster_index']);
            $this->appendDataElement($dom, $nodeElement, 'd2', Arr::get($node, 'paper.doi'));
            $this->appendDataElement($dom, $nodeElement, 'd3', Arr::get($node, 'paper.year'));
            $metrics = $node['metrics'] ?? [];
            $this->appendDataElement($dom, $nodeElement, 'd4', $metrics['pagerank'] ?? null);
            $this->appendDataElement($dom, $nodeElement, 'd5', $metrics['betweenness'] ?? null);
            $this->appendDataElement($dom, $nodeElement, 'd6', $metrics['degree'] ?? null);
        }

        foreach ($data['edges'] as $edge) {
            $edgeElement = $dom->createElement('edge');
            $edgeElement->setAttribute('id', $edge['id']);
            $edgeElement->setAttribute('source', $edge['source']);
            $edgeElement->setAttribute('target', $edge['target']);
            $graphElement->appendChild($edgeElement);
        }

        $contents = $dom->saveXML();
        if ($contents === false) {
            throw new RuntimeException('Failed to render GraphML document.');
        }

        return new ExportArtifact(
            filename: 'shabakah_snapshot_' . $snapshot->id . '.graphml',
            contents: $contents,
            format: 'graphml',
            description: 'GraphML export including node metrics.'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildGexf(GraphSnapshot $snapshot, array $data): ExportArtifact
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $gexf = $dom->createElement('gexf');
        $gexf->setAttribute('xmlns', 'http://www.gexf.net/1.3draft');
        $gexf->setAttribute('version', '1.3');
        $dom->appendChild($gexf);

        $meta = $dom->createElement('meta');
        $meta->setAttribute('lastmodifieddate', date('Y-m-d'));
        $meta->appendChild($dom->createElement('creator', 'Shabakah'));
        $meta->appendChild($dom->createElement('description', (string) ($data['project']['name'] ?? 'Graph snapshot')));
        $gexf->appendChild($meta);

        $graphElement = $dom->createElement('graph');
        $graphElement->setAttribute('mode', 'static');
        $graphElement->setAttribute('defaultedgetype', 'directed');
        $gexf->appendChild($graphElement);

        $attributes = $dom->createElement('attributes');
        $attributes->setAttribute('class', 'node');
        $graphElement->appendChild($attributes);

        $attributeDefinitions = [
            ['id' => 'cluster', 'title' => 'Cluster', 'type' => 'integer'],
            ['id' => 'doi', 'title' => 'DOI', 'type' => 'string'],
            ['id' => 'year', 'title' => 'Year', 'type' => 'string'],
            ['id' => 'pagerank', 'title' => 'PageRank', 'type' => 'double'],
            ['id' => 'betweenness', 'title' => 'Betweenness', 'type' => 'double'],
            ['id' => 'degree', 'title' => 'Degree', 'type' => 'double'],
        ];

        foreach ($attributeDefinitions as $definition) {
            $attribute = $dom->createElement('attribute');
            $attribute->setAttribute('id', $definition['id']);
            $attribute->setAttribute('title', $definition['title']);
            $attribute->setAttribute('type', $definition['type']);
            $attributes->appendChild($attribute);
        }

        $nodesElement = $dom->createElement('nodes');
        foreach ($data['nodes'] as $node) {
            $nodeElement = $dom->createElement('node');
            $nodeElement->setAttribute('id', (string) $node['id']);
            $nodeElement->setAttribute('label', (string) $node['label']);

            $attvalues = $dom->createElement('attvalues');
            $this->appendAttributeValue($dom, $attvalues, 'cluster', $node['cluster_index']);
            $this->appendAttributeValue($dom, $attvalues, 'doi', Arr::get($node, 'paper.doi'));
            $this->appendAttributeValue($dom, $attvalues, 'year', Arr::get($node, 'paper.year'));

            $metrics = $node['metrics'] ?? [];
            $this->appendAttributeValue($dom, $attvalues, 'pagerank', $metrics['pagerank'] ?? null);
            $this->appendAttributeValue($dom, $attvalues, 'betweenness', $metrics['betweenness'] ?? null);
            $this->appendAttributeValue($dom, $attvalues, 'degree', $metrics['degree'] ?? null);

            if ($attvalues->hasChildNodes()) {
                $nodeElement->appendChild($attvalues);
            }

            $nodesElement->appendChild($nodeElement);
        }
        $graphElement->appendChild($nodesElement);

        $edgesElement = $dom->createElement('edges');
        foreach ($data['edges'] as $index => $edge) {
            $edgeElement = $dom->createElement('edge');
            $edgeElement->setAttribute('id', $edge['id'] ?? ('e' . $index));
            $edgeElement->setAttribute('source', $edge['source']);
            $edgeElement->setAttribute('target', $edge['target']);
            $edgesElement->appendChild($edgeElement);
        }
        $graphElement->appendChild($edgesElement);

        $contents = $dom->saveXML();
        if ($contents === false) {
            throw new RuntimeException('Failed to render GEXF document.');
        }

        return new ExportArtifact(
            filename: 'shabakah_snapshot_' . $snapshot->id . '.gexf',
            contents: $contents,
            format: 'gexf',
            description: 'GEXF export for Gephi-compatible visualization.'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildCytoscapeJson(GraphSnapshot $snapshot, array $data): ExportArtifact
    {
        $elements = [
            'nodes' => [],
            'edges' => [],
        ];

        foreach ($data['nodes'] as $node) {
            $elements['nodes'][] = [
                'data' => [
                    'id' => (string) $node['id'],
                    'label' => $node['label'],
                    'cluster_index' => $node['cluster_index'],
                    'cluster_id' => $node['cluster_id'],
                    'paper' => $node['paper'],
                    'metrics' => $node['metrics'],
                ],
            ];
        }

        foreach ($data['edges'] as $edge) {
            $elements['edges'][] = [
                'data' => [
                    'id' => $edge['id'],
                    'source' => $edge['source'],
                    'target' => $edge['target'],
                    'attributes' => $edge['attributes'],
                ],
            ];
        }

        $payload = [
            'project' => $data['project'],
            'snapshot' => $data['snapshot'],
            'analysis' => $data['analysis'],
            'metrics' => $data['metrics'],
            'gaps' => $data['gaps'],
            'clusters' => $data['clusters'],
            'elements' => $elements,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new RuntimeException('Failed to encode Cytoscape JSON export.');
        }

        return new ExportArtifact(
            filename: 'shabakah_snapshot_' . $snapshot->id . '.json',
            contents: $json,
            format: 'cytoscape',
            description: 'Cytoscape-compatible JSON export including node and cluster metadata.'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildCsvArchive(GraphSnapshot $snapshot, array $data): ExportArtifact
    {
        $papersHeader = ['paper_id', 'openalex_id', 'title', 'doi', 'year', 'cluster_index', 'pagerank', 'betweenness', 'degree'];
        $papersRows = [];

        foreach ($data['nodes'] as $node) {
            $paper = $node['paper'];
            $metrics = $node['metrics'];

            $papersRows[] = [
                $paper['id'] ?? '',
                $paper['openalex_id'] ?? $node['id'],
                $paper['title'] ?? $node['label'],
                $paper['doi'] ?? '',
                $paper['year'] ?? '',
                $node['cluster_index'] ?? '',
                $metrics['pagerank'] ?? '',
                $metrics['betweenness'] ?? '',
                $metrics['degree'] ?? '',
            ];
        }

        $edgesHeader = ['source', 'target', 'weight'];
        $edgesRows = [];
        foreach ($data['edges'] as $edge) {
            $edgesRows[] = [
                $edge['source'],
                $edge['target'],
                $edge['attributes']['weight'] ?? '',
            ];
        }

        $clustersHeader = ['cluster_id', 'cluster_index', 'size', 'paper_ids', 'labels'];
        $clustersRows = [];
        foreach ($data['clusters'] as $cluster) {
            $labels = [];
            foreach ($cluster['labels'] as $lang => $label) {
                $labels[] = $lang . ':' . $label;
            }

            $clustersRows[] = [
                $cluster['id'],
                $cluster['index'],
                $cluster['size'],
                implode('|', $cluster['paper_ids']),
                implode('|', $labels),
            ];
        }

        $archivePath = tempnam(sys_get_temp_dir(), 'shabakah_export_');
        if ($archivePath === false) {
            throw new RuntimeException('Unable to allocate temporary file for CSV archive.');
        }

        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($archivePath);
            throw new RuntimeException('Unable to create CSV archive file.');
        }

        $zip->addFromString('papers.csv', $this->buildCsv($papersHeader, $papersRows));
        $zip->addFromString('edges.csv', $this->buildCsv($edgesHeader, $edgesRows));
        $zip->addFromString('clusters.csv', $this->buildCsv($clustersHeader, $clustersRows));
        $zip->close();

        $contents = file_get_contents($archivePath);
        @unlink($archivePath);

        if ($contents === false) {
            throw new RuntimeException('Unable to read generated CSV archive.');
        }

        return new ExportArtifact(
            filename: 'shabakah_snapshot_' . $snapshot->id . '.zip',
            contents: $contents,
            format: 'csv',
            description: 'ZIP archive containing papers.csv, edges.csv, and clusters.csv.'
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildBibtex(GraphSnapshot $snapshot, array $data): ExportArtifact
    {
        $entries = [];
        foreach ($data['nodes'] as $node) {
            $paper = $node['paper'];
            if (! is_array($paper)) {
                continue;
            }

            $key = $this->buildBibtexKey($paper, (string) $node['id']);

            $fields = [];
            $fields['title'] = $paper['title'] ?? $node['label'];
            if (! empty($paper['year'])) {
                $fields['year'] = (string) $paper['year'];
            }
            if (! empty($paper['doi'])) {
                $fields['doi'] = $paper['doi'];
            }
            if (! empty($paper['venue'])) {
                $fields['journal'] = $paper['venue'];
            }
            if (! empty($paper['language'])) {
                $fields['language'] = $paper['language'];
            }
            if (! empty($paper['citation_count'])) {
                $fields['note'] = 'Citations: ' . $paper['citation_count'];
            }

            $authors = $this->formatAuthors($paper['authors'] ?? []);
            if ($authors !== null) {
                $fields['author'] = $authors;
            }

            if (! empty($paper['openalex_id'])) {
                $fields['url'] = 'https://openalex.org/' . $paper['openalex_id'];
            }

            $entries[] = $this->renderBibtexEntry($key, $fields);
        }

        $contents = implode("\n\n", $entries);
        if ($contents === '') {
            $contents = "% Generated BibTeX contained no papers";
        }

        return new ExportArtifact(
            filename: 'shabakah_snapshot_' . $snapshot->id . '.bib',
            contents: $contents . "\n",
            format: 'bibtex',
            description: 'BibTeX export of snapshot papers.'
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function prepareData(GraphSnapshot $snapshot): array
    {
        $stats = $snapshot->stats ?? [];
        $graph = $stats['graph'] ?? null;

        if (! is_array($graph) || ! isset($graph['nodes'], $graph['edges'])) {
            throw new InvalidArgumentException('Snapshot is missing graph structure. Rebuild the snapshot before exporting.');
        }
        $graphMetadata = is_array($graph['metadata'] ?? null) ? $graph['metadata'] : [];

        $snapshot->loadMissing(['project.papers', 'clusters']);
        $project = $snapshot->project;
        $papers = $project ? $project->getRelationValue('papers') : null;

        $paperByExternalId = [];
        $paperByPrimaryKey = [];

        if ($papers !== null) {
            foreach ($papers as $paper) {
                if ($paper->openalex_id) {
                    $paperByExternalId[(string) $paper->openalex_id] = $paper;
                }
                $paperByPrimaryKey[(string) $paper->id] = $paper;
            }
        }

        $clusters = $snapshot->getRelationValue('clusters');
        if ($clusters === null) {
            $clusters = $snapshot->clusters()->get();
        }

        $clusterLabels = [];
        $clusterByNode = [];
        $clusterIds = [];

        foreach ($clusters as $cluster) {
            $clusterIds[] = $cluster->id;
            $paperIds = is_array($cluster->paper_ids) ? $cluster->paper_ids : [];
            foreach ($paperIds as $paperId) {
                $clusterByNode[(string) $paperId] = [
                    'cluster_id' => $cluster->id,
                    'cluster_index' => $cluster->cluster_index,
                ];
            }
        }

        if ($clusterIds !== []) {
            $summaries = Summary::query()
                ->where('summarizable_type', Cluster::class)
                ->whereIn('summarizable_id', $clusterIds)
                ->get();

            foreach ($summaries as $summary) {
                $clusterLabels[$summary->summarizable_id][$summary->lang] = $summary->title;
            }
        }

        $metrics = is_array($stats['metrics'] ?? null) ? $stats['metrics'] : [];
        $gaps = is_array($stats['gaps'] ?? null) ? $stats['gaps'] : [];
        $analysis = is_array($snapshot->analysis_params) ? $snapshot->analysis_params : [];

        $nodes = [];
        foreach ($graph['nodes'] as $nodeId) {
            $nodeId = (string) $nodeId;
            $paper = $paperByExternalId[$nodeId] ?? $paperByPrimaryKey[$nodeId] ?? null;
            $paperMeta = is_array($graphMetadata[$nodeId] ?? null) ? $graphMetadata[$nodeId] : [];

            $paperData = [
                'id' => $paper?->id,
                'openalex_id' => $paper?->openalex_id ?? ($paperMeta['openalex_id'] ?? $nodeId),
                's2_id' => $paper?->s2_id ?? ($paperMeta['s2_id'] ?? null),
                'doi' => $paper?->doi ?? ($paperMeta['doi'] ?? null),
                'title' => $paper?->title ?? ($paperMeta['title'] ?? null),
                'year' => $paper?->year ?? ($paperMeta['year'] ?? null),
                'venue' => $paper?->venue ?? ($paperMeta['venue'] ?? null),
                'language' => $paper?->language ?? ($paperMeta['language'] ?? null),
                'citation_count' => $paper?->citation_count ?? ($paperMeta['citation_count'] ?? null),
                'authors' => $paper?->authors_json ?? (is_array($paperMeta['authors'] ?? null) ? $paperMeta['authors'] : []),
            ];

            $metricsForNode = [
                'pagerank' => $metrics['pagerank'][$nodeId] ?? null,
                'betweenness' => $metrics['betweenness'][$nodeId] ?? null,
                'degree' => $metrics['degree'][$nodeId] ?? null,
            ];

            $clusterInfo = $clusterByNode[$nodeId] ?? ['cluster_id' => null, 'cluster_index' => null];

            $nodes[] = [
                'id' => $nodeId,
                'label' => $paperData['title'] ?? $nodeId,
                'paper' => $paperData,
                'cluster_id' => $clusterInfo['cluster_id'],
                'cluster_index' => $clusterInfo['cluster_index'],
                'metrics' => $metricsForNode,
            ];
        }

        $edges = [];
        foreach ($graph['edges'] as $index => $edge) {
            $source = isset($edge['from']) ? (string) $edge['from'] : '';
            $target = isset($edge['to']) ? (string) $edge['to'] : '';

            if ($source === '' || $target === '') {
                continue;
            }

            $edges[] = [
                'id' => $edge['id'] ?? ('e' . $index),
                'source' => $source,
                'target' => $target,
                'attributes' => is_array($edge['attributes'] ?? null) ? $edge['attributes'] : [],
            ];
        }

        $clustersData = [];
        foreach ($clusters as $cluster) {
            $paperIds = array_values(array_map('strval', is_array($cluster->paper_ids) ? $cluster->paper_ids : []));
            $clustersData[] = [
                'id' => $cluster->id,
                'index' => $cluster->cluster_index,
                'size' => count($paperIds),
                'paper_ids' => $paperIds,
                'metrics' => is_array($cluster->metrics) ? $cluster->metrics : [],
                'labels' => $clusterLabels[$cluster->id] ?? [],
            ];
        }

        $createdAt = $snapshot->created_at;
        $createdAtIso = null;
        if ($createdAt !== null && method_exists($createdAt, 'toISOString')) {
            $createdAtIso = $createdAt->toISOString();
        } elseif (is_string($createdAt)) {
            $createdAtIso = $createdAt;
        }

        $projectStats = is_array($stats['project'] ?? null) ? $stats['project'] : [];
        $projectData = [
            'id' => $projectStats['id'] ?? ($project?->id ?? null),
            'name' => $projectStats['name'] ?? ($project?->name ?? null),
        ];

        return [
            'project' => $projectData,
            'snapshot' => [
                'id' => $snapshot->id,
                'type' => $snapshot->type,
                'created_at' => $createdAtIso,
                'modularity' => $snapshot->modularity_score,
            ],
            'nodes' => $nodes,
            'edges' => $edges,
            'clusters' => $clustersData,
            'metrics' => $metrics,
            'gaps' => $gaps,
            'analysis' => $analysis,
        ];
    }

    /**
     * @param list<string> $header
     * @param list<array<int, scalar|null>> $rows
     */
    private function buildCsv(array $header, array $rows): string
    {
        $handle = fopen('php://temp', 'rb+');
        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary memory stream for CSV.');
        }

        fputcsv($handle, $header, ',', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn ($value) => is_float($value) ? number_format($value, 6, '.', '') : $value, $row), ',', '"', '\\');
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        if ($csv === false) {
            throw new RuntimeException('Failed to read generated CSV contents.');
        }

        return $csv;
    }

    private function appendDataElement(DOMDocument $dom, DOMElement $parent, string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $data = $dom->createElement('data');
        $data->setAttribute('key', $key);
        $data->appendChild($dom->createTextNode((string) $value));
        $parent->appendChild($data);
    }

    private function appendAttributeValue(DOMDocument $dom, DOMElement $parent, string $key, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $attr = $dom->createElement('attvalue');
        $attr->setAttribute('for', $key);
        $attr->setAttribute('value', (string) $value);
        $parent->appendChild($attr);
    }

    /**
     * @param array<string, mixed> $paper
     */
    private function buildBibtexKey(array $paper, string $fallback): string
    {
        if (! empty($paper['doi'])) {
            $key = preg_replace('/[^a-z0-9]+/i', '_', (string) $paper['doi']);
            return trim((string) $key, '_');
        }

        if (! empty($paper['title'])) {
            $words = preg_split('/\s+/u', strtolower((string) $paper['title'])) ?: [];
            $slug = implode('', array_slice(array_map(static fn ($w) => preg_replace('/[^a-z0-9]/', '', $w), $words), 0, 3));
            if ($slug !== '') {
                return $slug;
            }
        }

        return 'entry_' . preg_replace('/[^a-z0-9]/i', '_', $fallback);
    }

    /**
     * @param array<int, mixed>|null $authors
     */
    private function formatAuthors(?array $authors): ?string
    {
        if ($authors === null) {
            return null;
        }

        $names = [];
        foreach ($authors as $author) {
            if (is_array($author) && isset($author['name'])) {
                $names[] = $author['name'];
            } elseif (is_string($author)) {
                $names[] = $author;
            }
        }

        if ($names === []) {
            return null;
        }

        return implode(' and ', $names);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function renderBibtexEntry(string $key, array $fields): string
    {
        $lines = [];
        foreach ($fields as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $escaped = $this->escapeBibtex((string) $value);
            $lines[] = "  {$name} = {{" . $escaped . "}}";
        }

        return "@article{{{$key},\n" . implode("\n", $lines) . "\n}";
    }

    private function escapeBibtex(string $value): string
    {
        return str_replace(['\\', '{', '}'], ['\\\\', '\\{', '\\}'], $value);
    }
}





