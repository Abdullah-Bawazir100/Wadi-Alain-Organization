<?php

namespace App\Modules\RecycleBin\Application\DTOs;

use App\Shared\Support\ByteFormatter;

final readonly class RecycleBinDepartmentStatsDTO
{
    public function __construct(
        public ?int $departmentId,
        public string $departmentName,
        public bool $isActive,
        public bool $isGeneral,
        public int $deletedFoldersCount,
        public int $deletedFilesCount,
        public int $reclaimableSizeBytes,
    ) {}

    /**
     * @return array{
     *     department_id: ?int,
     *     department_name: string,
     *     is_active: bool,
     *     is_general: bool,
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
            'department_id' => $this->departmentId,
            'department_name' => $this->departmentName,
            'is_active' => $this->isActive,
            'is_general' => $this->isGeneral,
            'deleted_folders_count' => $this->deletedFoldersCount,
            'deleted_files_count' => $this->deletedFilesCount,
            'total_deleted_count' => $this->deletedFoldersCount + $this->deletedFilesCount,
            'reclaimable_size_bytes' => $this->reclaimableSizeBytes,
            'reclaimable_size_human' => ByteFormatter::format($this->reclaimableSizeBytes),
        ];
    }
}
