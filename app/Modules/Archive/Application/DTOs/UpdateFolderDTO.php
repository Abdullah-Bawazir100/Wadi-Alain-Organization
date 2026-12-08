<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class UpdateFolderDTO
{
    public function __construct(
        public int $folderId,
        public string $name,
    ) {}
}
