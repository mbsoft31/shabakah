<?php

namespace Shabakah\Infrastructure\LLM;

use Illuminate\Support\Facades\Log;
use Shabakah\Domain\Contracts\LlmSummarizer;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

class LlmManager implements LlmSummarizer
{
    private const MAX_LABEL_WORDS = 10;
    private const MAX_CONTEXT_CHARACTERS = 4000;

    /** @var array<string, mixed> */
    private array $config;

    private string $driver;

    private HttpClientInterface $http;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [], ?HttpClientInterface $http = null)
    {
        $this->config = $config;
        $this->driver = strtolower((string) ($config['driver'] ?? 'null'));
        $timeout = $this->resolveTimeout($config);

        $this->http = $http ?? HttpClient::create([
            'timeout' => $timeout,
        ]);
    }

    public function summarize(string $lang, string $prompt, array $context): string
    {
        $payload = [
            'lang' => $lang,
            'prompt' => $prompt,
            'context' => $context,
            'context_string' => $this->formatContextString($context, self::MAX_CONTEXT_CHARACTERS),
        ];

        return match ($this->driver) {
            'openai' => $this->summarizeWithOpenAi($payload),
            'ollama' => $this->summarizeWithOllama($payload),
            default => $this->fallbackSummary($payload),
        };
    }

    public function labelCluster(string $lang, array $paperTitles, array $keywords = []): string
    {
        $payload = [
            'lang' => $lang,
            'titles' => $paperTitles,
            'keywords' => $keywords,
        ];

        return match ($this->driver) {
            'openai' => $this->labelWithOpenAi($payload),
            'ollama' => $this->labelWithOllama($payload),
            default => $this->fallbackLabel($payload),
        };
    }

    /**
     * @param array{lang:string,prompt:string,context:array,context_string:string} $payload
     */
    private function summarizeWithOpenAi(array $payload): string
    {
        $cfg = $this->config['openai'] ?? [];
        $apiKey = $cfg['api_key'] ?? null;

        if (! $apiKey) {
            return $this->fallbackSummary($payload);
        }

        $messages = [
            [
                'role' => 'system',
                'content' => sprintf(
                    'You are an expert research analyst. Create concise bullet summaries in %s without citations.',
                    $payload['lang']
                ),
            ],
            [
                'role' => 'user',
                'content' => $this->composeSummaryPrompt($payload),
            ],
        ];

        try {
            $response = $this->http->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $cfg['model'] ?? 'gpt-4o-mini',
                    'temperature' => 0.2,
                    'max_tokens' => 280,
                    'messages' => $messages,
                ],
            ]);

            $data = $response->toArray(false);
            $content = $data['choices'][0]['message']['content'] ?? '';

            $normalized = $this->normalizeBullets($content, $payload['lang']);

            return $normalized !== '' ? $normalized : $this->fallbackSummary($payload);
        } catch (TransportExceptionInterface | HttpExceptionInterface | Throwable $e) {
            $this->logFailure('openai', $e);

            return $this->fallbackSummary($payload);
        }
    }

    /**
     * @param array{lang:string,titles:array<array-key,string>,keywords:array<array-key,string>} $payload
     */
    private function labelWithOpenAi(array $payload): string
    {
        $cfg = $this->config['openai'] ?? [];
        $apiKey = $cfg['api_key'] ?? null;

        if (! $apiKey) {
            return $this->fallbackLabel($payload);
        }

        $messages = [
            [
                'role' => 'system',
                'content' => sprintf(
                    'You assign short research cluster titles in %s. Respond with at most %d words.',
                    $payload['lang'],
                    self::MAX_LABEL_WORDS
                ),
            ],
            [
                'role' => 'user',
                'content' => $this->composeLabelPrompt($payload),
            ],
        ];

        try {
            $response = $this->http->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'model' => $cfg['model'] ?? 'gpt-4o-mini',
                    'temperature' => 0.2,
                    'max_tokens' => 32,
                    'messages' => $messages,
                ],
            ]);

            $data = $response->toArray(false);
            $content = $data['choices'][0]['message']['content'] ?? '';

            $label = $this->sanitizeLabel($content, $payload);

            return $label !== '' ? $label : $this->fallbackLabel($payload);
        } catch (TransportExceptionInterface | HttpExceptionInterface | Throwable $e) {
            $this->logFailure('openai', $e);

            return $this->fallbackLabel($payload);
        }
    }

    /**
     * @param array{lang:string,prompt:string,context:array,context_string:string} $payload
     */
    private function summarizeWithOllama(array $payload): string
    {
        $cfg = $this->config['ollama'] ?? [];
        $host = rtrim((string) ($cfg['host'] ?? 'http://localhost:11434'), '/');
        $model = $cfg['model'] ?? 'llama3';

        $body = [
            'model' => $model,
            'prompt' => $this->composeOllamaSummaryPrompt($payload),
            'stream' => false,
            'options' => [
                'temperature' => 0.2,
            ],
        ];

        try {
            $response = $this->http->request('POST', $host . '/api/generate', [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'json' => $body,
            ]);

            $data = $response->toArray(false);
            $content = $data['response'] ?? '';

            $normalized = $this->normalizeBullets($content, $payload['lang']);

            return $normalized !== '' ? $normalized : $this->fallbackSummary($payload);
        } catch (TransportExceptionInterface | HttpExceptionInterface | Throwable $e) {
            $this->logFailure('ollama', $e);

            return $this->fallbackSummary($payload);
        }
    }

    /**
     * @param array{lang:string,titles:array<array-key,string>,keywords:array<array-key,string>} $payload
     */
    private function labelWithOllama(array $payload): string
    {
        $cfg = $this->config['ollama'] ?? [];
        $host = rtrim((string) ($cfg['host'] ?? 'http://localhost:11434'), '/');
        $model = $cfg['model'] ?? 'llama3';

        $body = [
            'model' => $model,
            'prompt' => $this->composeOllamaLabelPrompt($payload),
            'stream' => false,
            'options' => [
                'temperature' => 0.1,
            ],
        ];

        try {
            $response = $this->http->request('POST', $host . '/api/generate', [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'json' => $body,
            ]);

            $data = $response->toArray(false);
            $content = $data['response'] ?? '';

            $label = $this->sanitizeLabel($content, $payload);

            return $label !== '' ? $label : $this->fallbackLabel($payload);
        } catch (TransportExceptionInterface | HttpExceptionInterface | Throwable $e) {
            $this->logFailure('ollama', $e);

            return $this->fallbackLabel($payload);
        }
    }

    /**
     * @param array{lang:string,prompt:string,context:array,context_string:string} $payload
     */
    private function fallbackSummary(array $payload): string
    {
        $lang = strtolower($payload['lang']);
        $items = $this->flattenContext($payload['context']);

        if ($items === []) {
            $items = [$payload['prompt']];
        }

        $items = array_slice($items, 0, 3);
        $prefix = $lang === 'ar' ? '(ar) ' : '';

        $bullets = [];
        foreach ($items as $item) {
            $sanitized = $this->sanitizeText($item, 200);
            if ($sanitized === '') {
                continue;
            }

            $bullets[] = '- ' . $prefix . $sanitized;
        }

        if ($bullets === []) {
            $bullets[] = '- ' . ($lang === 'ar' ? '(ar) ' : '') . 'insight unavailable';
        }

        return implode("\n", $bullets);
    }

    /**
     * @param array{lang:string,titles:array<array-key,string>,keywords:array<array-key,string>} $payload
     */
    private function fallbackLabel(array $payload): string
    {
        $titles = array_filter(
            array_map(
                static fn (?string $title): string => $title !== null ? trim($title) : '',
                $payload['titles']
            ),
            static fn (string $title): bool => $title !== ''
        );

        $source = $titles !== [] ? $titles : array_filter(array_map('trim', $payload['keywords']));

        $text = $source[0] ?? 'Research Cluster';
        $words = $this->extractWords($text);

        if ($words === []) {
            $words = ['research', 'cluster'];
        }

        $maxWords = self::MAX_LABEL_WORDS;
        $lang = strtolower($payload['lang']);
        if ($lang === 'ar') {
            $maxWords -= 1;
        }

        $words = array_slice($words, 0, max(1, $maxWords));
        $label = $this->wordsToTitle($words);

        if ($lang === 'ar') {
            $label = 'AR ' . $label;
        }

        return trim($label);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolveTimeout(array $config): float
    {
        $driver = strtolower((string) ($config['driver'] ?? 'null'));
        $timeout = $config[$driver]['timeout'] ?? ($config['openai']['timeout'] ?? 15);

        return max(1.0, (float) $timeout);
    }

    /**
     * @param array<int|string, mixed> $context
     */
    private function formatContextString(array $context, int $limit): string
    {
        $parts = $this->flattenContext($context);
        $text = implode("\n", $parts);

        return $this->truncateText($text, $limit);
    }

    /**
     * @param array<int|string, mixed> $context
     * @return list<string>
     */
    private function flattenContext(array $context): array
    {
        $items = [];
        foreach ($context as $value) {
            if (is_string($value) || is_numeric($value)) {
                $items[] = (string) $value;
                continue;
            }

            if (is_array($value)) {
                $items = array_merge($items, $this->flattenContext($value));
            }
        }

        return array_values(array_filter(array_map('trim', $items), static fn (string $item): bool => $item !== ''));
    }

    /**
     * @param array{lang:string,prompt:string,context:array,context_string:string} $payload
     */
    private function composeSummaryPrompt(array $payload): string
    {
        $segments = [
            'Task: ' . $payload['prompt'],
            'Context:',
            $payload['context_string'],
            'Return 3-5 bullet points.',
        ];

        return implode("\n", array_filter($segments, static fn ($part): bool => $part !== ''));
    }

    /**
     * @param array{lang:string,titles:array<array-key,string>,keywords:array<array-key,string>} $payload
     */
    private function composeLabelPrompt(array $payload): string
    {
        $lines = ['Titles:'];
        foreach (array_slice($payload['titles'], 0, 10) as $title) {
            $lines[] = '- ' . $title;
        }

        if ($payload['keywords']) {
            $lines[] = 'Keywords: ' . implode(', ', array_slice($payload['keywords'], 0, 10));
        }

        $lines[] = sprintf('Respond with at most %d words.', self::MAX_LABEL_WORDS);

        return implode("\n", array_filter($lines, static fn ($line): bool => $line !== ''));
    }

    /**
     * @param array{lang:string,prompt:string,context:array,context_string:string} $payload
     */
    private function composeOllamaSummaryPrompt(array $payload): string
    {
        return implode("\n", [
            'You are an analyst. Summarize the following research context in bullet points.',
            'Language: ' . $payload['lang'],
            'Task: ' . $payload['prompt'],
            'Context:',
            $payload['context_string'],
            'Return 3 concise bullets and avoid citations.',
        ]);
    }

    /**
     * @param array{lang:string,titles:array<array-key,string>,keywords:array<array-key,string>} $payload
     */
    private function composeOllamaLabelPrompt(array $payload): string
    {
        $lines = [
            'You are naming a research cluster.',
            'Language: ' . $payload['lang'],
            'Titles:',
        ];

        foreach (array_slice($payload['titles'], 0, 10) as $title) {
            $lines[] = '- ' . $title;
        }

        if ($payload['keywords']) {
            $lines[] = 'Keywords: ' . implode(', ', array_slice($payload['keywords'], 0, 10));
        }

        $lines[] = 'Return a title with at most ' . self::MAX_LABEL_WORDS . ' words.';

        return implode("\n", $lines);
    }

    /**
     * @param array{lang:string,titles:array<array-key,string>,keywords:array<array-key,string>} $payload
     */
    private function sanitizeLabel(string $label, array $payload): string
    {
        $clean = strip_tags($label);
        $clean = preg_replace('/[\r\n]+/', ' ', $clean) ?? '';
        $clean = preg_replace('/\[[^\]]*]/', '', $clean) ?? '';
        $clean = preg_replace('/[^\pL\pN\s-]/u', ' ', $clean) ?? '';
        $clean = trim($clean);

        if ($clean === '') {
            return '';
        }

        $words = array_filter(preg_split('/\s+/u', $clean) ?: []);
        $lang = strtolower($payload['lang']);
        $maxWords = $lang === 'ar' ? self::MAX_LABEL_WORDS - 1 : self::MAX_LABEL_WORDS;

        $words = array_slice($words, 0, max(1, $maxWords));
        $label = $this->wordsToTitle($words);

        if ($lang === 'ar') {
            $label = 'AR ' . $label;
        }

        return trim($label);
    }

    /**
     * @param list<string> $words
     */
    private function wordsToTitle(array $words): string
    {
        if ($words === []) {
            return '';
        }

        $mapped = array_map([$this, 'titleCaseWord'], $words);

        return implode(' ', array_filter($mapped, static fn (string $word): bool => $word !== ''));
    }

    private function titleCaseWord(string $word): string
    {
        $trimmed = trim($word, " \t\n\r\0\x0B-_\"'.,;:()[]{}");
        if ($trimmed === '') {
            return '';
        }

        return mb_convert_case($trimmed, MB_CASE_TITLE, 'UTF-8');
    }

    private function sanitizeText(string $text, int $limit): string
    {
        $clean = strip_tags($text);
        $clean = preg_replace('/\[[^\]]*]/', '', $clean) ?? '';
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $clean = trim($clean);

        return $this->truncateText($clean, $limit);
    }

    /**
     * @return list<string>
     */
    private function extractWords(string $text): array
    {
        $clean = preg_replace('/[^\pL\pN\s-]/u', ' ', $text) ?? '';
        $words = preg_split('/\s+/u', strtolower(trim($clean))) ?: [];

        return array_values(array_filter(
            array_map(
                static fn (string $word): string => trim($word, "-_\"'.,;:()[]{}"),
                $words
            ),
            static fn (string $word): bool => $word !== ''
        ));
    }

    private function truncateText(string $text, int $limit): string
    {
        if ($limit <= 0 || mb_strlen($text) <= $limit) {
            return $text;
        }

        $slice = mb_substr($text, 0, $limit);
        $lastSpace = mb_strrpos($slice, ' ');
        if ($lastSpace !== false) {
            $slice = mb_substr($slice, 0, $lastSpace);
        }

        return rtrim($slice) . '...';
    }

    private function normalizeBullets(string $text, string $lang): string
    {
        $lines = preg_split('/\r?\n/', trim($text)) ?: [];
        $bullets = [];
        $prefix = strtolower($lang) === 'ar' ? '(ar) ' : '';

        foreach ($lines as $line) {
            $clean = preg_replace('/^[\-*\d\.\)\s]+/', '', $line) ?? '';
            $clean = $this->sanitizeText($clean, 200);
            if ($clean === '') {
                continue;
            }

            $bullets[] = '- ' . $prefix . $clean;
        }

        return implode("\n", $bullets);
    }

    private function logFailure(string $driver, Throwable $e): void
    {
        if (class_exists(Log::class)) {
            Log::warning('Shabakah LLM driver failed', [
                'driver' => $driver,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
