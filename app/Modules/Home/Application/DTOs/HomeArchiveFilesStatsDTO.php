<?php

namespace App\Modules\Home\Application\DTOs;

/**
 * Immutable archive file-type breakdown payload for the Home overview stats.
 */
final readonly class HomeArchiveFilesStatsDTO
{
    public function __construct(
        public int $totalFiles = 0,
        public int $files = 0,
        public int $images = 0,
        public int $otherFiles = 0,
    ) {}

    /**
     * @return array{
     *     total_files: int,
     *     files: int,
     *     images: int,
     *     other_files: int
     * }
     */
    public function toArray(): array
    {
        return [
            'total_files' => $this->totalFiles,
            'files' => $this->files,
            'images' => $this->images,
            'other_files' => $this->otherFiles,
        ];
    }
}
