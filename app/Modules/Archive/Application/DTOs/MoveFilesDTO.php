<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class MoveFilesDTO
{
    /**
     * @param  list<int>  $fileIds
     */
    public function __construct(
        public array $fileIds,
        public ?int $targetFolderId = null,
    ) {}
}
