<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class UpdateFileDTO
{
    public function __construct(
        public int $fileId,
        public string $originalName,
    ) {}
}
