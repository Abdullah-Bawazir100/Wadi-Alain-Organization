<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class ConfirmArchiveFileItemDTO
{
    public function __construct(
        public string $storageKey,
        public string $originalName,
        public ?string $mimeType = null,
        public ?int $size = null,
        public ?string $thumbnailKey = null,
    ) {}
}
