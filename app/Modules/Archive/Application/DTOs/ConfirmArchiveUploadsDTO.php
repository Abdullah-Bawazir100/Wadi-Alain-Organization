<?php

namespace App\Modules\Archive\Application\DTOs;

final readonly class ConfirmArchiveUploadsDTO
{
    /**
     * @param  list<ConfirmArchiveFileItemDTO>  $files
     */
    public function __construct(
        public int $folderId,
        public array $files,
    ) {}
}
