<?php

namespace App\Modules\Archive\Application\DTOs;

use Illuminate\Http\UploadedFile;

final readonly class UploadArchiveFilesDTO
{
    /**
     * @param  list<UploadedFile>  $files
     */
    public function __construct(
        public int $folderId,
        public array $files,
    ) {}
}
