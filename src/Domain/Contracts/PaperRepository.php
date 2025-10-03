<?php
namespace Shabakah\Domain\Contracts;

use Shabakah\Domain\DTO\PaperDTO;
use Shabakah\Domain\Models\Paper;

interface PaperRepository {
    public function upsertFromDTO(PaperDTO $dto): Paper;
}
