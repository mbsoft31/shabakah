<?php
namespace Shabakah\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Shabakah\Application\Exports\SnapshotExportService;
use Shabakah\Domain\Models\GraphSnapshot;

class ExportGraphCommand extends Command
{
    protected $signature = 'shabakah:export {snapshot : Snapshot ID} {--format=graphml}';
    protected $description = 'Export a graph snapshot to storage.';

    public function handle(SnapshotExportService $exporter): int
    {
        $snapshot = GraphSnapshot::with(['project.papers', 'clusters'])->findOrFail((int) $this->argument('snapshot'));
        $format = (string) $this->option('format');
        $disk = config('shabakah.exports.disk', 'local');

        try {
            $artifact = $exporter->generate($snapshot, $format);
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());
            return 1;
        }

        Storage::disk($disk)->put($artifact->filename, $artifact->contents);

        $snapshot->export_path = $artifact->filename;
        $snapshot->save();

        $this->info("Exported snapshot to {$artifact->filename} ({$artifact->description}) on disk '{$disk}'.");
        return 0;
    }
}
