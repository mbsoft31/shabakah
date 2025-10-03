<?php
namespace Shabakah\Laravel\Console;

use Illuminate\Console\Command;
use Shabakah\Domain\Models\GraphSnapshot;
use Illuminate\Support\Facades\Storage;

class ExportGraphCommand extends Command
{
    protected $signature = 'shabakah:export {snapshot : Snapshot ID} {--format=graphml}';
    protected $description = 'Export a graph snapshot to storage (stub).';

    public function handle(): int
    {
        $snapshot = GraphSnapshot::findOrFail((int) $this->argument('snapshot'));
        $format = (string) $this->option('format');
        $filename = "shabakah_snapshot_{$snapshot->id}.{$format}";
        $disk = config('shabakah.exports.disk', 'local');

        // Stub export: write minimal JSON/GraphML placeholder
        $payload = json_encode(['stats' => $snapshot->stats, 'format' => $format], JSON_PRETTY_PRINT);
        Storage::disk($disk)->put($filename, $payload);

        $snapshot->export_path = $filename;
        $snapshot->save();

        $this->info("Exported snapshot to {$filename} on disk '{$disk}'.");
        return 0;
    }
}
