<?php

namespace App\Modules\Archive\Application\DTOs;

use App\Models\Folder;

final readonly class FolderDetailsResultDTO
{
    /**
     * @param  list<array{id: int, name: string}>  $breadcrumbs
     */
    public function __construct(
        public Folder $folder,
        public string $s3Path,
        public array $breadcrumbs,
    ) {}
}
