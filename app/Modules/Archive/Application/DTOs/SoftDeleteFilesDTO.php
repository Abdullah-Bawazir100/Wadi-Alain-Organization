<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class SoftDeleteFilesDTO
{
    /**
     * @param  list<int>  $fileIds
     */
    public function __construct(
        public array $fileIds,
    ) {}
}
