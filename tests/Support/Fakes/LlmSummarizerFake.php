<?php

namespace Shabakah\Tests\Support\Fakes;

use Shabakah\Domain\Contracts\LlmSummarizer;

class LlmSummarizerFake implements LlmSummarizer
{
    public function summarize(string $lang, string $prompt, array $context): string
    {
        $marker = strtolower($lang) === 'ar' ? '(ar)' : '(en)';
        $items = $this->flatten($context);

        if ($items === []) {
            $items = [$prompt];
        }

        $items = array_slice($items, 0, 3);
        $bullets = [];
        foreach ($items as $item) {
            $bullets[] = '- ' . $marker . ' ' . $this->truncate($item, 80);
        }

        return implode("\n", $bullets);
    }

    public function labelCluster(string $lang, array $paperTitles, array $keywords = []): string
    {
        $prefix = strtoupper($lang) === 'AR' ? 'AR' : 'EN';
        $source = array_values(array_filter(
            array_map(
                static fn (?string $value): string => $value !== null ? trim($value) : '',
                $paperTitles
            ),
            static fn (string $value): bool => $value !== ''
        ));

        if ($source === []) {
            $source = array_values(array_filter(array_map('trim', $keywords)));
        }

        $text = $source[0] ?? 'Research Cluster';
        $words = $this->extractWords($text);

        if ($words === []) {
            $words = ['cluster'];
        }

        $core = array_slice($words, 0, 9);
        $label = $prefix . ' ' . implode(' ', array_map('ucfirst', $core));
        $labelWords = preg_split('/\s+/', trim($label)) ?: [];

        if (count($labelWords) > 10) {
            $label = implode(' ', array_slice($labelWords, 0, 10));
        }

        return trim($label);
    }

    /**
     * @param array<int|string, mixed> $context
     * @return list<string>
     */
    private function flatten(array $context): array
    {
        $items = [];
        foreach ($context as $value) {
            if (is_string($value) || is_numeric($value)) {
                $items[] = (string) $value;
                continue;
            }

            if (is_array($value)) {
                $items = array_merge($items, $this->flatten($value));
            }
        }

        return array_values(array_filter(array_map('trim', $items), static fn (string $item): bool => $item !== ''));
    }

    private function truncate(string $value, int $limit): string
    {
        $clean = preg_replace('/\s+/', ' ', strip_tags($value)) ?? '';
        $clean = trim($clean);

        if (strlen($clean) <= $limit) {
            return $clean;
        }

        $slice = substr($clean, 0, $limit);
        $pos = strrpos($slice, ' ');
        if ($pos !== false) {
            $slice = substr($slice, 0, $pos);
        }

        return rtrim($slice) . '...';
    }

    /**
     * @return list<string>
     */
    private function extractWords(string $text): array
    {
        $clean = preg_replace('/[^\pL\pN\s-]/u', ' ', $text) ?? '';
        $parts = preg_split('/\s+/u', strtolower(trim($clean))) ?: [];

        return array_values(array_filter(
            array_map(
                static fn (string $word): string => trim($word, "-_\"'.,;:()[]{}"),
                $parts
            ),
            static fn (string $word): bool => $word !== ''
        ));
    }
}
