<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class MoveFolderDTO
{
    public function __construct(
        public int $folderId,
        public ?int $targetParentId,
    ) {}
}
