<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class PresignArchiveUploadsDTO
{
    /**
     * @param  list<PresignArchiveFileItemDTO>  $files
     */
    public function __construct(
        public int $folderId,
        public array $files,
    ) {}
}
