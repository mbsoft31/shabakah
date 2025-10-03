<?php
namespace Shabakah\Application\Services;

use Shabakah\Domain\Contracts\LlmSummarizer;
use Shabakah\Domain\Models\GraphSnapshot;
use Shabakah\Domain\Models\Cluster;
use Shabakah\Domain\Models\Summary;
use Shabakah\Domain\Models\Paper;

class LabelingService
{
    public function __construct(private LlmSummarizer $llm){}

    public function labelClusters(GraphSnapshot $snap, string $lang = 'en'): void
    {
        foreach ($snap->clusters as $cluster) {
            $titles = Paper::whereIn('id', $cluster->paper_ids ?? [])->pluck('title')->all();
            $label  = $this->llm->labelCluster($lang, $titles);

            Summary::updateOrCreate(
                ['summarizable_type' => Cluster::class, 'summarizable_id' => $cluster->id, 'lang' => $lang],
                ['title' => $label, 'summary' => null, 'meta' => ['method' => 'label']]
            );
        }
    }
}
