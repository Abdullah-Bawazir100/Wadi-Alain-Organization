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

    public function existsSiblingWithName(string $name, ?int $parentId): bool;

    /**
     * Return ordered breadcrumbs from root folder down to the given folder (inclusive).
     *
     * @return list<array{id: int, name: string}>
     */
    public function resolveAncestorChain(Folder $folder): array;

    public function paginate(FolderFilterDTO $filter): LengthAwarePaginator;
}
