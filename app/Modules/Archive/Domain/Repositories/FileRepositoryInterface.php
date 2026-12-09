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

    public function updateStatus(int $id, string $status): ?File;

    /**
     * @param  list<int>  $folderIds
     */
    public function hasInFlightUploadsInFolders(array $folderIds): bool;

    /**
     * @param  list<int>  $folderIds
     * @return Collection<int, File>
     */
    public function getUploadedFilesInFolders(array $folderIds): Collection;

    public function updateStorageKey(int $fileId, string $newStorageKey): void;

    public function updateThumbnailKey(int $fileId, ?string $thumbnailKey): void;

    public function paginate(FileFilterDTO $filter): LengthAwarePaginator;
}
