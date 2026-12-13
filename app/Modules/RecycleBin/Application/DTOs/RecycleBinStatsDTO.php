<?php

namespace App\Modules\RecycleBin\Application\DTOs;

final readonly class RecycleBinStatsDTO
{
    /**
     * @param  list<RecycleBinDepartmentStatsDTO>  $byDepartment
     */
    public function __construct(
        public int $deletedFoldersCount,
        public int $deletedFilesCount,
        public int $totalDeletedCount,
        public int $reclaimableSizeBytes,
        public RecycleBinFileTypesStatsDTO $fileTypes = new RecycleBinFileTypesStatsDTO,
        public array $byDepartment = [],
    ) {}

    /**
     * @return array{
     *     deleted_folders_count: int,
     *     deleted_files_count: int,
     *     total_deleted_count: int,
     *     reclaimable_size_bytes: int,
     *     reclaimable_size_human: string,
     *     file_types: array{
     *         pdf: array{label: string, count: int, size_bytes: int, size_human: string},
     *         word: array{label: string, count: int, size_bytes: int, size_human: string},
     *         excel: array{label: string, count: int, size_bytes: int, size_human: string},
     *         images_and_others: array{label: string, count: int, size_bytes: int, size_human: string}
     *     },
     *     by_department: list<array{
     *         department_id: ?int,
     *         department_name: string,
     *         is_active: bool,
     *         is_general: bool,
     *         deleted_folders_count: int,
     *         deleted_files_count: int,
     *         total_deleted_count: int,
     *         reclaimable_size_bytes: int,
     *         reclaimable_size_human: string
     *     }>
     * }
     */
    public function toArray(): array
    {
        return [
            'deleted_folders_count' => $this->deletedFoldersCount,
            'deleted_files_count' => $this->deletedFilesCount,
            'total_deleted_count' => $this->totalDeletedCount,
            'reclaimable_size_bytes' => $this->reclaimableSizeBytes,
            'reclaimable_size_human' => self::formatBytes($this->reclaimableSizeBytes),
            'file_types' => $this->fileTypes->toArray(),
            'by_department' => array_map(
                static fn (RecycleBinDepartmentStatsDTO $department): array => $department->toArray(),
                $this->byDepartment,
            ),
        ];
    }

    public static function formatBytes(int $bytes): string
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
