<?php
namespace Shabakah\Domain\Contracts;

interface LlmSummarizer {
    public function summarize(string $lang, string $prompt, array $context): string;
    public function labelCluster(string $lang, array $paperTitles, array $keywords = []): string;
}
