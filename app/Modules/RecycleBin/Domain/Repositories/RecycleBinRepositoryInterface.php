<?php

namespace App\Modules\RecycleBin\Domain\Repositories;

use App\Models\File;
use App\Models\Folder;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinFilterDTO;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinStatsDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface RecycleBinRepositoryInterface
{
    public function paginate(RecycleBinFilterDTO $filter): LengthAwarePaginator;

    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     */
    public function getStats(?array $accessibleDepartmentIds, ?int $departmentId = null): RecycleBinStatsDTO;

    public function findTrashedFolderById(int $id): ?Folder;

    public function findTrashedFolderWithContents(int $id): ?Folder;

    public function findTrashedFileById(int $id): ?File;

    public function findFolderIncludingTrashed(int $id): ?Folder;

    /**
     * Collect ordered ancestor folder chain from Root down to the given folder (including soft-deleted ancestors).
     *
     * @return list<Folder>
     */
    public function resolveAncestorModels(Folder $folder): array;

    /**
     * Collect the given folder ID plus all cascade-trashed descendant folder IDs (`deleted_with_parent = true`).
     *
     * @return list<int>
     */
    public function collectCascadeTrashedFolderIds(int $folderId): array;

    /**
     * Collect the given folder ID plus ALL descendant folder IDs bottom-up (for safe force-deletion).
     *
     * @return list<int>
     */
    public function collectAllDescendantFolderIdsBottomUp(int $folderId): array;

    /**
     * Restore a folder (and optionally its cascade-trashed subtree folders and files).
     *
     * @param  list<int>  $cascadeFolderIds
     */
    public function restoreFolder(Folder $folder, ?string $newName, bool $includeContents, array $cascadeFolderIds): Folder;

    /**
     * Restore a single trashed ancestor folder without touching unrelated deleted contents inside it.
     */
    public function restoreSingleFolderOnly(Folder $folder, ?string $newName = null): Folder;

    /**
     * Restore a trashed file back into its original folder (optionally renaming on conflict).
     */
    public function restoreFile(File $file, ?string $newOriginalName = null): File;

    /**
     * Collect all files (including trashed) inside the given folder IDs.
     *
     * @param  list<int>  $folderIds
     * @return Collection<int, File>
     */
    public function getAllFilesInFoldersWithTrashed(array $folderIds): Collection;

    /**
     * Permanently remove files and folders bottom-up from the database after AWS S3 objects are purged.
     *
     * @param  list<int>  $fileIds
     * @param  list<int>  $folderIdsBottomUp
     */
    public function forceDeleteFoldersAndFiles(array $fileIds, array $folderIdsBottomUp): void;

    /**
     * @param  list<int>  $fileIds
     */
    public function forceDeleteFiles(array $fileIds): void;

    /**
     * @param  list<int>|null  $accessibleDepartmentIds
     * @return array{folder_ids: list<int>, file_ids: list<int>}
     */
    public function collectAllAccessibleTrashedRootIds(?array $accessibleDepartmentIds): array;

    /**
     * Collect active sibling folder names under a given parent to prevent deleting shared S3 prefixes.
     *
     * @return list<string>
     */
    public function getActiveSiblingNames(?int $parentId): array;
}
