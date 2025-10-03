<?php
namespace Shabakah\Infrastructure\LLM;

use Shabakah\Domain\Contracts\LlmSummarizer;

class LlmManager implements LlmSummarizer
{
    public function __construct(private array $config = []) {}

    public function summarize(string $lang, string $prompt, array $context): string
    {
        return ''; // TODO: integrate OpenAI/Ollama
    }

    public function labelCluster(string $lang, array $paperTitles, array $keywords = []): string
    {
        // naive label: first significant token from first title
        return $paperTitles[0] ?? 'Cluster';
    }
}
