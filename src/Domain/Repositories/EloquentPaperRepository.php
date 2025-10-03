<?php
namespace Shabakah\Domain\Repositories;

use Shabakah\Domain\Contracts\PaperRepository;
use Shabakah\Domain\DTO\PaperDTO;
use Shabakah\Domain\Models\Paper;

class EloquentPaperRepository implements PaperRepository {
    public function upsertFromDTO(PaperDTO $dto): Paper
    {
        $attrs = [
            'title' => $dto->title,
            'abstract' => $dto->abstract,
            'authors_json' => $dto->authors,
            'year' => $dto->year,
            'venue' => $dto->venue,
            'citation_count' => $dto->citation_count,
            'raw' => $dto->raw,
        ];
        $keys = array_filter([
            'openalex_id' => $dto->openalex_id,
            's2_id' => $dto->s2_id,
            'doi' => $dto->doi,
        ]);
        if (!$keys) { $keys = ['title' => $dto->title]; }
        return Paper::updateOrCreate($keys, $attrs);
    }
}
