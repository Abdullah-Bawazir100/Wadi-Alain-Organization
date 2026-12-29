<?php

namespace App\Modules\SharedLinks\Infrastructure\Repositories;

use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\DTOs\SharedLinkFilterDTO;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SharedLinkRepositoryImplementation implements SharedLinkRepositoryInterface
{
    public function create(array $attributes): SharedLink
    {
        $link = SharedLink::query()->create($attributes);

        return $this->hydrateRelations($link);
    }

    public function update(SharedLink $link, array $attributes): SharedLink
    {
        $link->forceFill($attributes)->save();

        return $this->hydrateRelations($link->refresh());
    }

    public function findByUuid(string $uuid): ?SharedLink
    {
        return SharedLink::query()
            ->with([
                'department:id,name,is_active',
                'creator:id,name',
                'revoker:id,name',
                'folder:id,name,department_id,parent_id,deleted_at',
                'file:id,original_name,extension,mime_type,size,status,folder_id,deleted_at',
            ])
            ->where('uuid', $uuid)
            ->first();
    }

    public function findByTokenHash(string $tokenHash): ?SharedLink
    {
        return SharedLink::query()
            ->where('token_hash', $tokenHash)
            ->first();
    }

    public function paginateForActor(SharedLinkFilterDTO $filter): LengthAwarePaginator
    {
        $now = now();

        return SharedLink::query()
            ->with([
                'department:id,name,is_active',
                'creator:id,name',
                'revoker:id,name',
                'folder:id,name,department_id,parent_id',
                'file:id,original_name,extension,mime_type,size,status,folder_id',
            ])
            ->when(
                $filter->onlyOwnLinks && $filter->actorId !== null,
                static fn (Builder $query) => $query->where('created_by', $filter->actorId)
            )
            ->when(
                $filter->onlyOwnLinks && $filter->actorId === null,
                static fn (Builder $query) => $query->whereRaw('1 = 0')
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
                $filter->departmentId !== null,
                static fn (Builder $query) => $query->where('department_id', $filter->departmentId)
            )
            ->when(
                $filter->resourceType !== null,
                static fn (Builder $query) => $query->where('resource_type', $filter->resourceType)
            )
            ->when(
                $filter->status === 'active',
                static fn (Builder $query) => $query
                    ->whereNull('revoked_at')
                    ->where(static function (Builder $exp) use ($now): void {
                        $exp->whereNull('expires_at')
                            ->orWhere('expires_at', '>', $now);
                    })
            )
            ->when(
                $filter->status === 'expired',
                static fn (Builder $query) => $query
                    ->whereNull('revoked_at')
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $now)
            )
            ->when(
                $filter->status === 'revoked',
                static fn (Builder $query) => $query->whereNotNull('revoked_at')
            )
            ->when(
                $filter->search !== null,
                static function (Builder $query) use ($filter): void {
                    $term = '%'.$filter->search.'%';

                    $query->where(static function (Builder $searchQuery) use ($term): void {
                        $searchQuery->where('title', 'like', $term)
                            ->orWhere(static function (Builder $folderMatch) use ($term): void {
                                $folderMatch->where('resource_type', SharedLink::TYPE_FOLDER)
                                    ->whereHas('folder', static fn (Builder $fq) => $fq->withTrashed()->where('name', 'like', $term));
                            })
                            ->orWhere(static function (Builder $fileMatch) use ($term): void {
                                $fileMatch->where('resource_type', SharedLink::TYPE_FILE)
                                    ->whereHas('file', static fn (Builder $fileQ) => $fileQ->withTrashed()->where('original_name', 'like', $term));
                            });
                    });
                }
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }

    public function revoke(SharedLink $link, ?int $revokedBy = null): SharedLink
    {
        $link->forceFill([
            'revoked_at' => now(),
            'revoked_by' => $revokedBy,
        ])->save();

        return $this->hydrateRelations($link->refresh());
    }

    public function recordAccess(SharedLink $link): void
    {
        SharedLink::query()
            ->whereKey($link->id)
            ->update([
                'access_count' => $link->access_count + 1,
                'last_accessed_at' => now(),
            ]);
    }

    public function recordDownload(SharedLink $link): void
    {
        SharedLink::query()
            ->whereKey($link->id)
            ->update([
                'download_count' => $link->download_count + 1,
                'last_accessed_at' => now(),
            ]);
    }

    public function revokeForFolders(array $folderIds, ?int $revokedBy = null): void
    {
        if ($folderIds === []) {
            return;
        }

        $now = now();

        SharedLink::query()
            ->where('resource_type', SharedLink::TYPE_FOLDER)
            ->whereIn('resource_id', $folderIds)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => $now,
                'revoked_by' => $revokedBy,
                'updated_at' => $now,
            ]);

        $fileIds = File::withTrashed()
            ->whereIn('folder_id', $folderIds)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $this->revokeForFiles($fileIds, $revokedBy);
    }

    public function revokeForFiles(array $fileIds, ?int $revokedBy = null): void
    {
        if ($fileIds === []) {
            return;
        }

        $now = now();

        SharedLink::query()
            ->where('resource_type', SharedLink::TYPE_FILE)
            ->whereIn('resource_id', $fileIds)
            ->whereNull('revoked_at')
            ->update([
                'revoked_at' => $now,
                'revoked_by' => $revokedBy,
                'updated_at' => $now,
            ]);
    }

    public function purgeForFolders(array $folderIds): void
    {
        if ($folderIds === []) {
            return;
        }

        SharedLink::withTrashed()
            ->where('resource_type', SharedLink::TYPE_FOLDER)
            ->whereIn('resource_id', $folderIds)
            ->forceDelete();
    }

    public function purgeForFiles(array $fileIds): void
    {
        if ($fileIds === []) {
            return;
        }

        SharedLink::withTrashed()
            ->where('resource_type', SharedLink::TYPE_FILE)
            ->whereIn('resource_id', $fileIds)
            ->forceDelete();
    }

    public function findActiveFolder(int $id): ?Folder
    {
        return Folder::query()
            ->with(['department:id,name,is_active'])
            ->withCount(['children', 'files'])
            ->find($id);
    }

    public function findActiveFile(int $id): ?File
    {
        return File::query()
            ->with(['folder:id,name,department_id,parent_id'])
            ->where('status', File::STATUS_UPLOADED)
            ->find($id);
    }

    public function getActiveChildFolders(int $folderId, ?string $search = null): Collection
    {
        return Folder::query()
            ->where('parent_id', $folderId)
            ->when(
                $search !== null,
                static fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%')
            )
            ->withCount([
                'children',
                'files' => static fn (Builder $q) => $q->where('status', File::STATUS_UPLOADED),
            ])
            ->orderBy('name')
            ->get();
    }

    public function paginateActiveFilesInFolder(int $folderId, PublicShareFolderFilterDTO $filter): LengthAwarePaginator
    {
        return File::query()
            ->where('folder_id', $folderId)
            ->where('status', File::STATUS_UPLOADED)
            ->when(
                $filter->search !== null,
                static fn (Builder $query) => $query->where('original_name', 'like', '%'.$filter->search.'%')
            )
            ->orderBy('original_name')
            ->paginate($filter->perPage, ['*'], 'page', $filter->page);
    }

    public function resolveScopedAncestorChain(Folder $targetFolder, int $sharedRootFolderId): ?array
    {
        $chain = [
            [
                'id' => (int) $targetFolder->id,
                'name' => (string) $targetFolder->name,
            ],
        ];

        if ((int) $targetFolder->id === $sharedRootFolderId) {
            return $chain;
        }

        $visited = [(int) $targetFolder->id => true];
        $currentParentId = $targetFolder->parent_id !== null ? (int) $targetFolder->parent_id : null;

        while ($currentParentId !== null && ! isset($visited[$currentParentId])) {
            $visited[$currentParentId] = true;

            $parent = Folder::query()
                ->select(['id', 'name', 'parent_id'])
                ->find($currentParentId);

            if ($parent === null) {
                return null;
            }

            array_unshift($chain, [
                'id' => (int) $parent->id,
                'name' => (string) $parent->name,
            ]);

            if ((int) $parent->id === $sharedRootFolderId) {
                return $chain;
            }

            $currentParentId = $parent->parent_id !== null ? (int) $parent->parent_id : null;
        }

        return null;
    }

    private function hydrateRelations(SharedLink $link): SharedLink
    {
        return $link->load([
            'department:id,name,is_active',
            'creator:id,name',
            'revoker:id,name',
            'folder:id,name,department_id,parent_id',
            'file:id,original_name,extension,mime_type,size,status,folder_id',
        ]);
    }
}
