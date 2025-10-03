<?php

use Shabakah\Infrastructure\LLM\LlmManager;
use Shabakah\Tests\Support\Fakes\LlmSummarizerFake;

it("fake driver returns deterministic labels within word limit", function (): void {
    $fake = new LlmSummarizerFake();
    $titles = ['Vision transformers for graphs', 'Graph embeddings'];

    $first = $fake->labelCluster('en', $titles);
    $second = $fake->labelCluster('en', $titles);

    expect($first)->toBe($second)
        ->and(str_word_count($first))->toBeLessThanOrEqual(10)
        ->and(str_starts_with($first, 'EN '))->toBeTrue();
});

it("manager null driver respects language when labeling", function (): void {
    $manager = new LlmManager(['driver' => 'null']);

    $label = $manager->labelCluster('ar', ['Graph attention networks'], ['transformers']);

    expect(str_word_count($label))->toBeLessThanOrEqual(10)
        ->and(str_starts_with($label, 'AR '))->toBeTrue();
});

it("manager null driver summarizes context into language-marked bullets", function (): void {
    $manager = new LlmManager(['driver' => 'null']);

    $context = [
        'titles' => ['Graph diffusion for knowledge', 'Neural citation bridges'],
        'insights' => ['Bridging nodes link transformers and graph research.'],
    ];

    $first = $manager->summarize('ar', 'Summarize the cluster', $context);
    $second = $manager->summarize('ar', 'Summarize the cluster', $context);

    expect($first)->toBe($second);

    $lines = array_filter(explode("\n", $first));
    expect(count($lines))->toBeGreaterThanOrEqual(1);

    foreach ($lines as $line) {
        expect($line)->toStartWith('- (ar) ')
            ->and(strlen($line))->toBeGreaterThan(6);
    }
});
