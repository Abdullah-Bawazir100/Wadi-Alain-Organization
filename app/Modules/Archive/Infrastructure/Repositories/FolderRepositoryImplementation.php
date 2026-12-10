<?php

namespace App\Modules\Archive\Infrastructure\Repositories;

use App\Models\File;
use App\Models\Folder;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FolderRepositoryImplementation implements FolderRepositoryInterface
{
    public function create(array $attributes): Folder
    {
        $folder = Folder::query()->create($attributes);

        return $folder->load(['department:id,name,is_active', 'creator:id,name'])
            ->loadCount(['children', 'files']);
    }

    public function findRootFolder(string $rootName): ?Folder
    {
        $normalized = mb_strtolower(trim($rootName));

        return Folder::query()
            ->whereNull('parent_id')
            ->whereRaw('LOWER(name) = ?', [$normalized])
            ->first()
            ?? Folder::query()
                ->whereNull('parent_id')
                ->orderBy('id')
                ->first();
    }

    public function findOrCreateRootFolder(string $rootName, ?int $createdBy = null): Folder
    {
        $normalized = mb_strtolower(trim($rootName));

        $root = Folder::withTrashed()
            ->whereNull('parent_id')
            ->whereRaw('LOWER(name) = ?', [$normalized])
            ->first();

        if ($root !== null) {
            if ($root->trashed()) {
                $root->restore();
            }
        } else {
            $root = Folder::query()->create([
                'name' => trim($rootName),
                'department_id' => null,
                'parent_id' => null,
                'created_by' => $createdBy,
            ]);
        }

        // Attach any previously created top-level folders (that had parent_id = null) under the root folder
        Folder::query()
            ->whereNull('parent_id')
            ->whereKeyNot($root->id)
            ->update(['parent_id' => $root->id]);

        return $root;
    }

    public function findById(int $id): ?Folder
    {
        return Folder::query()
            ->with(['department:id,name,is_active', 'creator:id,name'])
            ->withCount(['children', 'files'])
            ->find($id);
    }

    public function findByIdWithContents(int $id): ?Folder
    {
        return Folder::query()
            ->with([
                'department:id,name,is_active',
                'creator:id,name',
                'childrenRecursive',
                'files' => static function ($query): void {
                    $query->with(['uploader:id,name'])
                        ->latest('id');
                },
            ])
            ->withCount(['children', 'files'])
            ->find($id);
    }

    public function existsSiblingWithName(string $name, ?int $parentId, ?int $excludeFolderId = null): bool
    {
        $normalized = mb_strtolower(trim($name));

        return Folder::query()
            ->when(
                $excludeFolderId !== null,
                static fn (Builder $q) => $q->whereKeyNot($excludeFolderId),
            )
            ->when(
                $parentId === null,
                static fn (Builder $q) => $q->whereNull('parent_id'),
                static fn (Builder $q) => $q->where('parent_id', $parentId),
            )
            ->whereRaw('LOWER(name) = ?', [$normalized])
            ->exists();
    }

    public function findDepartmentFolderUnderParent(int $departmentId, int $parentId): ?Folder
    {
        return Folder::query()
            ->with(['department:id,name,is_active', 'creator:id,name'])
            ->withCount(['children', 'files'])
            ->where('parent_id', $parentId)
            ->where('department_id', $departmentId)
            ->first();
    }

    public function findSiblingByName(string $name, int $parentId): ?Folder
    {
        $normalized = mb_strtolower(trim($name));

        return Folder::query()
            ->with(['department:id,name,is_active', 'creator:id,name'])
            ->withCount(['children', 'files'])
            ->where('parent_id', $parentId)
            ->whereRaw('LOWER(name) = ?', [$normalized])
            ->first();
    }

    public function assignDepartment(Folder $folder, int $departmentId): Folder
    {
        $folder->forceFill(['department_id' => $departmentId])->save();

        return $folder->refresh()
            ->load(['department:id,name,is_active', 'creator:id,name'])
            ->loadCount(['children', 'files']);
    }

    public function updateName(Folder $folder, string $newName): Folder
    {
        $folder->forceFill(['name' => trim($newName)])->save();

        return $folder->refresh()
            ->load(['department:id,name,is_active', 'creator:id,name', 'childrenRecursive'])
            ->loadCount(['children', 'files']);
    }

    public function resolveAncestorChain(Folder $folder): array
    {
        $chain = [
            [
                'id' => (int) $folder->id,
                'name' => (string) $folder->name,
            ],
        ];

        $visited = [(int) $folder->id => true];
        $currentParentId = $folder->parent_id !== null ? (int) $folder->parent_id : null;

        while ($currentParentId !== null && ! isset($visited[$currentParentId])) {
            $visited[$currentParentId] = true;

            $parent = Folder::withTrashed()
                ->select(['id', 'name', 'parent_id'])
                ->find($currentParentId);

            if ($parent === null) {
                break;
            }

            array_unshift($chain, [
                'id' => (int) $parent->id,
                'name' => (string) $parent->name,
            ]);

            $currentParentId = $parent->parent_id !== null ? (int) $parent->parent_id : null;
        }

        return $chain;
    }

    public function collectSubtreeFolderIds(int $folderId): array
    {
        return $this->collectDescendants($folderId, includeTrashed: false);
    }

    public function collectSubtreeFolderIdsWithTrashed(int $folderId): array
    {
        return $this->collectDescendants($folderId, includeTrashed: true);
    }

    /**
     * @return list<int>
     */
    private function collectDescendants(int $folderId, bool $includeTrashed): array
    {
        $collected = [$folderId];
        $currentLevelIds = [$folderId];

        while ($currentLevelIds !== []) {
            $query = $includeTrashed ? Folder::withTrashed() : Folder::query();

            /** @var list<int> $childIds */
            $childIds = $query
                ->whereIn('parent_id', $currentLevelIds)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $newChildIds = array_values(array_diff($childIds, $collected));

            if ($newChildIds === []) {
                break;
            }

            array_push($collected, ...$newChildIds);
            $currentLevelIds = $newChildIds;
        }

        return $collected;
    }

    public function moveSubtree(
        Folder $folder,
        int $newParentId,
        ?int $newDepartmentId,
        array $subtreeFolderIds,
    ): Folder {
        DB::transaction(static function () use ($folder, $newParentId, $newDepartmentId, $subtreeFolderIds): void {
            $folder->forceFill([
                'parent_id' => $newParentId,
                'department_id' => $newDepartmentId,
            ])->save();

            if ($subtreeFolderIds !== []) {
                Folder::query()
                    ->whereIn('id', $subtreeFolderIds)
                    ->update(['department_id' => $newDepartmentId]);
            }
        });

        return $folder->refresh()
            ->load(['department:id,name,is_active', 'creator:id,name', 'childrenRecursive'])
            ->loadCount(['children', 'files']);
    }

    public function softDeleteSubtree(
        Folder $folder,
        array $activeSubtreeFolderIds,
        ?int $deletedBy,
    ): array {
        $now = now();
        $descendantFolderIds = array_values(array_filter(
            $activeSubtreeFolderIds,
            static fn (int $id): bool => $id !== (int) $folder->id
        ));

        return DB::transaction(static function () use ($folder, $activeSubtreeFolderIds, $descendantFolderIds, $deletedBy, $now): array {
            $deletedFilesCount = File::query()
                ->whereIn('folder_id', $activeSubtreeFolderIds)
                ->update([
                    'deleted_at' => $now,
                    'deleted_by' => $deletedBy,
                    'deleted_with_parent' => true,
                    'updated_at' => $now,
                ]);

            $deletedSubfoldersCount = 0;

            if ($descendantFolderIds !== []) {
                $deletedSubfoldersCount = Folder::query()
                    ->whereIn('id', $descendantFolderIds)
                    ->update([
                        'deleted_at' => $now,
                        'deleted_by' => $deletedBy,
                        'deleted_with_parent' => true,
                        'updated_at' => $now,
                    ]);
            }

            Folder::query()
                ->whereKey($folder->id)
                ->update([
                    'deleted_at' => $now,
                    'deleted_by' => $deletedBy,
                    'deleted_with_parent' => false,
                    'updated_at' => $now,
                ]);

            return [
                'deleted_subfolders_count' => $deletedSubfoldersCount,
                'deleted_files_count' => $deletedFilesCount,
            ];
        });
    }

    public function paginate(FolderFilterDTO $filter): LengthAwarePaginator
    {
        return Folder::query()
            ->with(['department:id,name,is_active', 'creator:id,name', 'childrenRecursive'])
            ->withCount(['children', 'files'])
            ->when(
                $filter->excludeFolderId !== null,
                static fn (Builder $query) => $query->whereKeyNot($filter->excludeFolderId)
            )
            ->when(
                $filter->hasParentFilter,
                static fn (Builder $query) => $filter->parentId === null
                    ? $query->whereNull('parent_id')
                    : $query->where('parent_id', $filter->parentId),
                static fn (Builder $query) => (! $filter->allLevels && $filter->search === null)
                    ? $query->whereNull('parent_id')
                    : $query,
            )
            ->when(
                $filter->departmentId !== null,
                static fn (Builder $query) => $query->where('department_id', $filter->departmentId)
            )
            ->when(
                $filter->search !== null,
                static fn (Builder $query) => $query->where('name', 'like', '%'.$filter->search.'%')
            )
            ->orderBy('name')
            ->paginate($filter->perPage);
    }
}
