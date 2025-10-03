<?php
namespace Shabakah\Laravel\Console;

use Illuminate\Console\Command;
use Shabakah\Application\Services\LabelingService;
use Shabakah\Domain\Models\GraphSnapshot;

class LabelClustersCommand extends Command
{
    protected $signature = 'shabakah:graph:label {snapshot : Snapshot ID} {--lang=ar}';
    protected $description = 'Use LLM to label clusters for a snapshot.';

    public function handle(LabelingService $service): int
    {
        $snapshot = GraphSnapshot::findOrFail((int) $this->argument('snapshot'));
        $service->labelClusters($snapshot, (string) $this->option('lang'));
        $this->info("Labeled clusters for snapshot {$snapshot->id}.");
        return 0;
    }
}
