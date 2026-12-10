<?php

namespace App\Modules\RecycleBin\Infrastructure\Repositories;

use App\Models\File;
use App\Models\Folder;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinFilterDTO;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinStatsDTO;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecycleBinRepositoryImplementation implements RecycleBinRepositoryInterface
{
    public function paginate(RecycleBinFilterDTO $filter): LengthAwarePaginator
    {
        if ($filter->type === RecycleBinFilterDTO::TYPE_FOLDERS) {
            return $this->paginateFolders($filter);
        }

        if ($filter->type === RecycleBinFilterDTO::TYPE_FILES) {
            return $this->paginateFiles($filter);
        }

        return $this->paginateAll($filter);
    }

    public function getStats(?array $accessibleDepartmentIds, ?int $departmentId = null): RecycleBinStatsDTO
    {
        $folderQuery = Folder::onlyTrashed()
            ->when(
                $departmentId !== null,
                static fn (Builder $query) => $query->where('department_id', $departmentId)
            )
            ->when(
                $accessibleDepartmentIds !== null,
                static fn (Builder $query) => $query->where(static function (Builder $scope) use ($accessibleDepartmentIds): void {
                    $scope->whereNull('department_id');

                    if ($accessibleDepartmentIds !== []) {
                        $scope->orWhereIn('department_id', $accessibleDepartmentIds);
                    }
                })
            );

        $deletedFoldersCount = (int) $folderQuery->count();

        $fileQuery = File::onlyTrashed()
            ->whereHas('folder', static function (Builder $folderScope) use ($accessibleDepartmentIds, $departmentId): void {
                $folderScope->withTrashed();

                if ($departmentId !== null) {
                    $folderScope->where('department_id', $departmentId);
                }

                if ($accessibleDepartmentIds !== null) {
                    $folderScope->where(static function (Builder $scope) use ($accessibleDepartmentIds): void {
                        $scope->whereNull('department_id');

                        if ($accessibleDepartmentIds !== []) {
                            $scope->orWhereIn('department_id', $accessibleDepartmentIds);
                        }
                    });
                }
            });

        /** @var object{files_count: int|string|null, total_size: int|string|null}|null $fileAggregates */
        $fileAggregates = (clone $fileQuery)
            ->selectRaw('COUNT(*) as files_count, COALESCE(SUM(size), 0) as total_size')
            ->toBase()
            ->first();

        $deletedFilesCount = (int) ($fileAggregates->files_count ?? 0);
        $reclaimableSizeBytes = (int) ($fileAggregates->total_size ?? 0);

        return new RecycleBinStatsDTO(
            deletedFoldersCount: $deletedFoldersCount,
            deletedFilesCount: $deletedFilesCount,
            totalDeletedCount: $deletedFoldersCount + $deletedFilesCount,
            reclaimableSizeBytes: $reclaimableSizeBytes,
        );
    }

    public function findTrashedFolderById(int $id): ?Folder
    {
        return Folder::onlyTrashed()
            ->with(['department:id,name,is_active', 'creator:id,name', 'deletedBy:id,name'])
            ->withCount([
                'children as trashed_children_count' => static fn (Builder $query) => $query
                    ->onlyTrashed()
                    ->where('deleted_with_parent', true),
                'files as trashed_files_count' => static fn (Builder $query) => $query
                    ->onlyTrashed()
                    ->where('deleted_with_parent', true),
            ])
            ->find($id);
    }

    public function findTrashedFolderWithContents(int $id): ?Folder
    {
        return Folder::onlyTrashed()
            ->with([
                'department:id,name,is_active',
                'creator:id,name',
                'deletedBy:id,name',
                'childrenRecursiveWithTrashed',
                'filesWithTrashed',
            ])
            ->withCount([
                'children as trashed_children_count' => static fn (Builder $query) => $query
                    ->onlyTrashed()
                    ->where('deleted_with_parent', true),
                'files as trashed_files_count' => static fn (Builder $query) => $query
                    ->onlyTrashed()
                    ->where('deleted_with_parent', true),
            ])
            ->find($id);
    }

    public function findTrashedFileById(int $id): ?File
    {
        return File::onlyTrashed()
            ->with([
                'folder' => static fn ($query) => $query
                    ->withTrashed()
                    ->select(['id', 'name', 'department_id', 'parent_id', 'deleted_at'])
                    ->with('department:id,name,is_active'),
                'uploader:id,name',
                'deletedBy:id,name',
            ])
            ->find($id);
    }

    public function findFolderIncludingTrashed(int $id): ?Folder
    {
        return Folder::withTrashed()
            ->with(['department:id,name,is_active', 'creator:id,name'])
            ->find($id);
    }

    public function resolveAncestorModels(Folder $folder): array
    {
        $chain = [$folder];
        $visited = [(int) $folder->id => true];
        $currentParentId = $folder->parent_id !== null ? (int) $folder->parent_id : null;

        while ($currentParentId !== null && ! isset($visited[$currentParentId])) {
            $visited[$currentParentId] = true;

            $parent = Folder::withTrashed()
                ->with(['department:id,name,is_active', 'creator:id,name'])
                ->find($currentParentId);

            if ($parent === null) {
                break;
            }

            array_unshift($chain, $parent);
            $currentParentId = $parent->parent_id !== null ? (int) $parent->parent_id : null;
        }

        return $chain;
    }

    public function collectCascadeTrashedFolderIds(int $folderId): array
    {
        $collected = [$folderId];
        $seen = [$folderId => true];
        $currentLevelIds = [$folderId];

        while ($currentLevelIds !== []) {
            /** @var list<int> $childIds */
            $childIds = Folder::onlyTrashed()
                ->whereIn('parent_id', $currentLevelIds)
                ->where('deleted_with_parent', true)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $newChildIds = [];

            foreach ($childIds as $childId) {
                if (! isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $collected[] = $childId;
                    $newChildIds[] = $childId;
                }
            }

            $currentLevelIds = $newChildIds;
        }

        return $collected;
    }

    public function collectAllDescendantFolderIdsBottomUp(int $folderId): array
    {
        $topDown = [$folderId];
        $seen = [$folderId => true];
        $currentLevelIds = [$folderId];

        while ($currentLevelIds !== []) {
            /** @var list<int> $childIds */
            $childIds = Folder::withTrashed()
                ->whereIn('parent_id', $currentLevelIds)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $newChildIds = [];

            foreach ($childIds as $childId) {
                if (! isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $topDown[] = $childId;
                    $newChildIds[] = $childId;
                }
            }

            $currentLevelIds = $newChildIds;
        }

        return array_reverse($topDown);
    }

    public function restoreFolder(Folder $folder, ?string $newName, bool $includeContents, array $cascadeFolderIds): Folder
    {
        $now = now();

        DB::transaction(static function () use ($folder, $newName, $includeContents, $cascadeFolderIds, $now): void {
            if ($includeContents) {
                $folderIds = $cascadeFolderIds !== [] ? $cascadeFolderIds : [(int) $folder->id];

                Folder::onlyTrashed()
                    ->whereIn('id', $folderIds)
                    ->update([
                        'deleted_at' => null,
                        'deleted_by' => null,
                        'deleted_with_parent' => false,
                        'updated_at' => $now,
                    ]);

                File::onlyTrashed()
                    ->whereIn('folder_id', $folderIds)
                    ->where('deleted_with_parent', true)
                    ->update([
                        'deleted_at' => null,
                        'deleted_by' => null,
                        'deleted_with_parent' => false,
                        'updated_at' => $now,
                    ]);
            } else {
                Folder::onlyTrashed()
                    ->whereKey($folder->id)
                    ->update([
                        'deleted_at' => null,
                        'deleted_by' => null,
                        'deleted_with_parent' => false,
                        'updated_at' => $now,
                    ]);

                // Promote direct cascade-trashed children & files to standalone Recycle Bin roots
                // so they remain visible when inspecting or emptying the Recycle Bin.
                Folder::onlyTrashed()
                    ->where('parent_id', $folder->id)
                    ->where('deleted_with_parent', true)
                    ->update([
                        'deleted_with_parent' => false,
                        'updated_at' => $now,
                    ]);

                File::onlyTrashed()
                    ->where('folder_id', $folder->id)
                    ->where('deleted_with_parent', true)
                    ->update([
                        'deleted_with_parent' => false,
                        'updated_at' => $now,
                    ]);
            }

            if ($newName !== null && $newName !== (string) $folder->name) {
                Folder::withTrashed()
                    ->whereKey($folder->id)
                    ->update([
                        'name' => $newName,
                        'updated_at' => $now,
                    ]);
            }
        });

        /** @var Folder $restored */
        $restored = Folder::query()
            ->with(['department:id,name,is_active', 'creator:id,name'])
            ->withCount(['children', 'files'])
            ->findOrFail($folder->id);

        return $restored;
    }

    public function restoreSingleFolderOnly(Folder $folder, ?string $newName = null): Folder
    {
        $now = now();
        $attributes = [
            'deleted_at' => null,
            'deleted_by' => null,
            'deleted_with_parent' => false,
            'updated_at' => $now,
        ];

        if ($newName !== null && $newName !== (string) $folder->name) {
            $attributes['name'] = $newName;
        }

        DB::transaction(static function () use ($folder, $attributes, $now): void {
            Folder::onlyTrashed()
                ->whereKey($folder->id)
                ->update($attributes);

            Folder::onlyTrashed()
                ->where('parent_id', $folder->id)
                ->where('deleted_with_parent', true)
                ->update([
                    'deleted_with_parent' => false,
                    'updated_at' => $now,
                ]);

            File::onlyTrashed()
                ->where('folder_id', $folder->id)
                ->where('deleted_with_parent', true)
                ->update([
                    'deleted_with_parent' => false,
                    'updated_at' => $now,
                ]);
        });

        /** @var Folder $restored */
        $restored = Folder::query()
            ->with(['department:id,name,is_active', 'creator:id,name'])
            ->withCount(['children', 'files'])
            ->findOrFail($folder->id);

        return $restored;
    }

    public function restoreFile(File $file, ?string $newOriginalName = null): File
    {
        $attributes = [
            'deleted_at' => null,
            'deleted_by' => null,
            'deleted_with_parent' => false,
            'updated_at' => now(),
        ];

        if ($newOriginalName !== null && $newOriginalName !== (string) $file->original_name) {
            $attributes['original_name'] = $newOriginalName;
        }

        File::onlyTrashed()
            ->whereKey($file->id)
            ->update($attributes);

        /** @var File $restored */
        $restored = File::query()
            ->with([
                'folder' => static fn ($query) => $query
                    ->select(['id', 'name', 'department_id', 'parent_id'])
                    ->with('department:id,name,is_active'),
                'uploader:id,name',
            ])
            ->findOrFail($file->id);

        return $restored;
    }

    public function getAllFilesInFoldersWithTrashed(array $folderIds): Collection
    {
        if ($folderIds === []) {
            return collect();
        }

        return File::withTrashed()
            ->whereIn('folder_id', $folderIds)
            ->orderBy('id')
            ->get();
    }

    public function forceDeleteFoldersAndFiles(array $fileIds, array $folderIdsBottomUp): void
    {
        DB::transaction(static function () use ($fileIds, $folderIdsBottomUp): void {
            if ($fileIds !== []) {
                File::withTrashed()
                    ->whereIn('id', $fileIds)
                    ->forceDelete();
            }

            // Delete leaf folders first, walking upward so FK cascades never orphan or nullify children prematurely.
            foreach ($folderIdsBottomUp as $folderId) {
                Folder::withTrashed()
                    ->whereKey($folderId)
                    ->forceDelete();
            }
        });
    }

    public function forceDeleteFiles(array $fileIds): void
    {
        if ($fileIds === []) {
            return;
        }

        DB::transaction(static function () use ($fileIds): void {
            File::withTrashed()
                ->whereIn('id', $fileIds)
                ->forceDelete();
        });
    }

    public function collectAllAccessibleTrashedRootIds(?array $accessibleDepartmentIds): array
    {
        $folderQuery = Folder::onlyTrashed()
            ->where('deleted_with_parent', false)
            ->whereNotNull('parent_id');

        if ($accessibleDepartmentIds !== null) {
            $folderQuery->where(static function (Builder $scope) use ($accessibleDepartmentIds): void {
                $scope->whereNull('department_id');

                if ($accessibleDepartmentIds !== []) {
                    $scope->orWhereIn('department_id', $accessibleDepartmentIds);
                }
            });
        }

        /** @var list<int> $folderIds */
        $folderIds = $folderQuery
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $fileQuery = File::onlyTrashed()
            ->where('deleted_with_parent', false);

        if ($accessibleDepartmentIds !== null) {
            $fileQuery->whereHas('folder', static function (Builder $folderQuery) use ($accessibleDepartmentIds): void {
                $folderQuery->withTrashed()
                    ->where(static function (Builder $scope) use ($accessibleDepartmentIds): void {
                        $scope->whereNull('department_id');

                        if ($accessibleDepartmentIds !== []) {
                            $scope->orWhereIn('department_id', $accessibleDepartmentIds);
                        }
                    });
            });
        }

        /** @var list<int> $fileIds */
        $fileIds = $fileQuery
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        return [
            'folder_ids' => $folderIds,
            'file_ids' => $fileIds,
        ];
    }

    public function getActiveSiblingNames(?int $parentId): array
    {
        return Folder::query()
            ->when(
                $parentId === null,
                static fn (Builder $query) => $query->whereNull('parent_id'),
                static fn (Builder $query) => $query->where('parent_id', $parentId),
            )
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();
    }

    private function paginateFolders(RecycleBinFilterDTO $filter): LengthAwarePaginator
    {
        return Folder::onlyTrashed()
            ->where('deleted_with_parent', false)
            ->with(['department:id,name,is_active', 'creator:id,name', 'deletedBy:id,name'])
            ->withCount([
                'children as trashed_children_count' => static fn (Builder $query) => $query
                    ->onlyTrashed()
                    ->where('deleted_with_parent', true),
                'files as trashed_files_count' => static fn (Builder $query) => $query
                    ->onlyTrashed()
                    ->where('deleted_with_parent', true),
            ])
            ->when(
                $filter->departmentId !== null,
                static fn (Builder $query) => $query->where('department_id', $filter->departmentId)
            )
            ->when(
                $filter->accessibleDepartmentIds !== null,
                static fn (Builder $query) => $query->where(static function (Builder $scope) use ($filter): void {
                    $scope->whereNull('department_id');
                    $ids = $filter->accessibleDepartmentIds ?? [];

                    if ($ids !== []) {
                        $scope->orWhereIn('department_id', $ids);
                    }
                })
            )
            ->when(
                $filter->search !== null,
                static fn (Builder $query) => $query->where('name', 'like', '%'.$filter->search.'%')
            )
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate($filter->perPage);
    }

    private function paginateFiles(RecycleBinFilterDTO $filter): LengthAwarePaginator
    {
        return File::onlyTrashed()
            ->where('deleted_with_parent', false)
            ->with([
                'folder' => static fn ($query) => $query
                    ->withTrashed()
                    ->select(['id', 'name', 'department_id', 'parent_id', 'deleted_at'])
                    ->with('department:id,name,is_active'),
                'uploader:id,name',
                'deletedBy:id,name',
            ])
            ->whereHas('folder', static function (Builder $folderQuery) use ($filter): void {
                $folderQuery->withTrashed();

                if ($filter->departmentId !== null) {
                    $folderQuery->where('department_id', $filter->departmentId);
                }

                if ($filter->accessibleDepartmentIds !== null) {
                    $ids = $filter->accessibleDepartmentIds;

                    $folderQuery->where(static function (Builder $scope) use ($ids): void {
                        $scope->whereNull('department_id');

                        if ($ids !== []) {
                            $scope->orWhereIn('department_id', $ids);
                        }
                    });
                }
            })
            ->when(
                $filter->search !== null,
                static fn (Builder $query) => $query->where('original_name', 'like', '%'.$filter->search.'%')
            )
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->paginate($filter->perPage);
    }

    private function paginateAll(RecycleBinFilterDTO $filter): LengthAwarePaginator
    {
        $folderSubQuery = DB::table('folders')
            ->selectRaw("'folder' as item_type, folders.id as item_id, folders.deleted_at as deleted_at")
            ->whereNotNull('folders.deleted_at')
            ->where('folders.deleted_with_parent', false)
            ->when(
                $filter->departmentId !== null,
                static fn (QueryBuilder $query) => $query->where('folders.department_id', $filter->departmentId)
            )
            ->when(
                $filter->accessibleDepartmentIds !== null,
                static fn (QueryBuilder $query) => $query->where(static function (QueryBuilder $scope) use ($filter): void {
                    $scope->whereNull('folders.department_id');
                    $ids = $filter->accessibleDepartmentIds ?? [];

                    if ($ids !== []) {
                        $scope->orWhereIn('folders.department_id', $ids);
                    }
                })
            )
            ->when(
                $filter->search !== null,
                static fn (QueryBuilder $query) => $query->where('folders.name', 'like', '%'.$filter->search.'%')
            );

        $fileSubQuery = DB::table('files')
            ->join('folders as parent_folders', 'parent_folders.id', '=', 'files.folder_id')
            ->selectRaw("'file' as item_type, files.id as item_id, files.deleted_at as deleted_at")
            ->whereNotNull('files.deleted_at')
            ->where('files.deleted_with_parent', false)
            ->when(
                $filter->departmentId !== null,
                static fn (QueryBuilder $query) => $query->where('parent_folders.department_id', $filter->departmentId)
            )
            ->when(
                $filter->accessibleDepartmentIds !== null,
                static fn (QueryBuilder $query) => $query->where(static function (QueryBuilder $scope) use ($filter): void {
                    $scope->whereNull('parent_folders.department_id');
                    $ids = $filter->accessibleDepartmentIds ?? [];

                    if ($ids !== []) {
                        $scope->orWhereIn('parent_folders.department_id', $ids);
                    }
                })
            )
            ->when(
                $filter->search !== null,
                static fn (QueryBuilder $query) => $query->where('files.original_name', 'like', '%'.$filter->search.'%')
            );

        $unionQuery = $folderSubQuery->unionAll($fileSubQuery);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $paginator */
        $paginator = DB::query()
            ->fromSub($unionQuery, 'recycle_bin_entries')
            ->orderByDesc('deleted_at')
            ->orderByDesc('item_id')
            ->paginate($filter->perPage);

        $rows = $paginator->getCollection();
        $folderIds = [];
        $fileIds = [];

        foreach ($rows as $row) {
            if ($row->item_type === 'folder') {
                $folderIds[] = (int) $row->item_id;
            } else {
                $fileIds[] = (int) $row->item_id;
            }
        }

        $foldersById = $folderIds !== []
            ? Folder::onlyTrashed()
                ->whereIn('id', $folderIds)
                ->with(['department:id,name,is_active', 'creator:id,name', 'deletedBy:id,name'])
                ->withCount([
                    'children as trashed_children_count' => static fn (Builder $query) => $query
                        ->onlyTrashed()
                        ->where('deleted_with_parent', true),
                    'files as trashed_files_count' => static fn (Builder $query) => $query
                        ->onlyTrashed()
                        ->where('deleted_with_parent', true),
                ])
                ->get()
                ->keyBy('id')
            : collect();

        $filesById = $fileIds !== []
            ? File::onlyTrashed()
                ->whereIn('id', $fileIds)
                ->with([
                    'folder' => static fn ($query) => $query
                        ->withTrashed()
                        ->select(['id', 'name', 'department_id', 'parent_id', 'deleted_at'])
                        ->with('department:id,name,is_active'),
                    'uploader:id,name',
                    'deletedBy:id,name',
                ])
                ->get()
                ->keyBy('id')
            : collect();

        $hydrated = $rows
            ->map(static fn (object $row): Folder|File|null => $row->item_type === 'folder'
                ? $foldersById->get((int) $row->item_id)
                : $filesById->get((int) $row->item_id)
            )
            ->filter()
            ->values();

        $paginator->setCollection($hydrated);

        return $paginator;
    }
}
