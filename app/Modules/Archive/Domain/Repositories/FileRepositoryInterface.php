<?php

namespace App\Modules\Archive\Domain\Repositories;

use App\Models\File;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface FileRepositoryInterface
{
    /**
     * @param  array{
     *     original_name: string,
     *     storage_key: string,
     *     thumbnail_key?: string|null,
     *     bucket: string,
     *     mime_type: string|null,
     *     extension: string|null,
     *     status: string,
     *     size: int,
     *     folder_id: int,
     *     uploaded_by: int|null
     * }  $attributes
     */
    public function create(array $attributes): File;

    public function findById(int $id): ?File;

    public function existsByStorageKey(string $storageKey): bool;

    public function existsWithNameInFolder(string $originalName, int $folderId, ?int $excludeFileId = null): bool;

    public function updateOriginalName(File $file, string $newName): File;

    public function moveFile(
        File $file,
        int $newFolderId,
        string $newStorageKey,
        ?string $newThumbnailKey,
    ): File;

    /**
     * Soft-delete active files into Recycle Bin without deleting from AWS S3.
     *
     * @param  list<int>  $fileIds
     */
    public function softDeleteFiles(array $fileIds, ?int $deletedBy): int;

    public function updateStatus(int $id, string $status): ?File;

    /**
     * @param  list<int>  $folderIds
     */
    public function hasInFlightUploadsInFolders(array $folderIds): bool;

    /**
     * @param  list<int>  $folderIds
     */
    public function countFilesInFolders(array $folderIds): int;

    /**
     * @param  list<int>  $folderIds
     * @return Collection<int, File>
     */
    public function getUploadedFilesInFolders(array $folderIds): Collection;

    /**
     * @param  list<int>  $folderIds
     * @return Collection<int, File>
     */
    public function getUploadedFilesInFoldersWithTrashed(array $folderIds): Collection;

    public function updateStorageKey(int $fileId, string $newStorageKey): void;

    public function updateThumbnailKey(int $fileId, ?string $thumbnailKey): void;

    public function paginate(FileFilterDTO $filter): LengthAwarePaginator;
}
