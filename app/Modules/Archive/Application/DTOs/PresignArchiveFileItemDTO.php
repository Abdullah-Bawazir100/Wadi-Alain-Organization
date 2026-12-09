<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class PresignArchiveFileItemDTO
{
    public function __construct(
        public string $originalName,
        public ?string $mimeType = null,
        public ?int $size = null,
    ) {}
}
