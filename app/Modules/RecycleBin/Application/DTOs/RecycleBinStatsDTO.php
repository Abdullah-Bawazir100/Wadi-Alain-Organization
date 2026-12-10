<?php

namespace App\Modules\RecycleBin\Application\DTOs;

final readonly class RecycleBinStatsDTO
{
    public function __construct(
        public int $deletedFoldersCount,
        public int $deletedFilesCount,
        public int $totalDeletedCount,
        public int $reclaimableSizeBytes,
    ) {}

    /**
     * @return array{
     *     deleted_folders_count: int,
     *     deleted_files_count: int,
     *     total_deleted_count: int,
     *     reclaimable_size_bytes: int,
     *     reclaimable_size_human: string
     * }
     */
    public function toArray(): array
    {
        return [
            'deleted_folders_count' => $this->deletedFoldersCount,
            'deleted_files_count' => $this->deletedFilesCount,
            'total_deleted_count' => $this->totalDeletedCount,
            'reclaimable_size_bytes' => $this->reclaimableSizeBytes,
            'reclaimable_size_human' => $this->formatBytes($this->reclaimableSizeBytes),
        ];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024, 2).' KB';
        }

        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 2).' MB';
        }

        return round($bytes / 1073741824, 2).' GB';
    }
}
