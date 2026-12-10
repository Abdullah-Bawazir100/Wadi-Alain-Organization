<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class SoftDeleteFoldersDTO
{
    /**
     * @param  list<int>  $folderIds
     */
    public function __construct(
        public array $folderIds,
        public bool $confirm = false,
    ) {}
}
