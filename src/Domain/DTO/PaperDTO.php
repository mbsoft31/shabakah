<?php
namespace Shabakah\Domain\DTO;

class PaperDTO {
    public function __construct(
        public readonly ?string $openalex_id,
        public readonly ?string $s2_id,
        public readonly ?string $doi,
        public readonly string $title,
        public readonly ?string $abstract = null,
        public readonly ?int $year = null,
        public readonly ?string $venue = null,
        public readonly array $authors = [],
        public readonly int $citation_count = 0,
        public readonly array $raw = [],
    ) {}
}
