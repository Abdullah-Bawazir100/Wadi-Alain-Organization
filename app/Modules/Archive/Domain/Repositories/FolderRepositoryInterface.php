<?php

namespace App\Modules\Archive\Domain\Repositories;

use App\Models\Folder;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface FolderRepositoryInterface
{
    /**
     * @param  array{name: string, department_id: int|null, parent_id: int|null, created_by: int|null}  $attributes
     */
    public function create(array $attributes): Folder;

    public function findRootFolder(string $rootName): ?Folder;

    public function findOrCreateRootFolder(string $rootName, ?int $createdBy = null): Folder;

    public function findById(int $id): ?Folder;

    public function findByIdWithContents(int $id): ?Folder;

    public function findDepartmentFolderUnderParent(int $departmentId, int $parentId): ?Folder;

    public function findSiblingByName(string $name, int $parentId): ?Folder;

    public function assignDepartment(Folder $folder, int $departmentId): Folder;

    public function updateName(Folder $folder, string $newName): Folder;

    public function existsSiblingWithName(string $name, ?int $parentId, ?int $excludeFolderId = null): bool;

    /**
     * Return ordered breadcrumbs from root folder down to the given folder (inclusive).
     *
     * @return list<array{id: int, name: string}>
     */
    public function resolveAncestorChain(Folder $folder): array;

    /**
     * Batch-resolve ordered breadcrumbs for each requested folder ID without N+1 queries.
     *
     * @param  list<int>  $folderIds
     * @return array<int, list<array{id: int, name: string}>>
     */
    public function resolveAncestorChainsByIds(array $folderIds): array;

    /**
     * Collect the IDs of the given folder and all its nested descendant folders.
     *
     * @return list<int>
     */
    public function collectSubtreeFolderIds(int $folderId): array;

    /**
     * Collect the IDs of the given folder and all descendant folders including soft-deleted ones.
     *
     * @return list<int>
     */
    public function collectSubtreeFolderIdsWithTrashed(int $folderId): array;

    /**
     * Move a folder under a new parent and propagate the new department_id (or null) across its entire subtree.
     *
     * @param  list<int>  $subtreeFolderIds
     */
    public function moveSubtree(
        Folder $folder,
        int $newParentId,
        ?int $newDepartmentId,
        array $subtreeFolderIds,
    ): Folder;

    /**
     * Soft-delete a root target folder and cascade soft-delete its active subtree folders & files
     * without removing anything from AWS S3.
     *
     * @param  list<int>  $activeSubtreeFolderIds
     * @return array{deleted_subfolders_count: int, deleted_files_count: int}
     */
    public function softDeleteSubtree(
        Folder $folder,
        array $activeSubtreeFolderIds,
        ?int $deletedBy,
    ): array;

    public function paginate(FolderFilterDTO $filter): LengthAwarePaginator;
}
