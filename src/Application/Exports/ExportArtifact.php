<?php

namespace Shabakah\Application\Exports;

class ExportArtifact
{
    public function __construct(
        public readonly string $filename,
        public readonly string $contents,
        public readonly string $format,
        public readonly string $description
    ) {
    }
}
