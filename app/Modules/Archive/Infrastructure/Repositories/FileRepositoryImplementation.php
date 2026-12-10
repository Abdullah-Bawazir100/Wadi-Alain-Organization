<?php

namespace App\Modules\Archive\Infrastructure\Repositories;

use App\Models\File;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FileRepositoryImplementation implements FileRepositoryInterface
{
    public function create(array $attributes): File
    {
        $file = File::query()->create($attributes);

        return $file->load(['folder:id,name,department_id,parent_id', 'uploader:id,name']);
    }

    public function findById(int $id): ?File
    {
        return File::query()
            ->with(['folder:id,name,department_id,parent_id', 'uploader:id,name'])
            ->find($id);
    }

    public function existsByStorageKey(string $storageKey): bool
    {
        return File::withTrashed()
            ->where('storage_key', $storageKey)
            ->exists();
    }

    public function existsWithNameInFolder(string $originalName, int $folderId, ?int $excludeFileId = null): bool
    {
        $normalized = mb_strtolower(trim($originalName));

        return File::query()
            ->where('folder_id', $folderId)
            ->when(
                $excludeFileId !== null,
                static fn (Builder $query) => $query->whereKeyNot($excludeFileId)
            )
            ->whereRaw('LOWER(original_name) = ?', [$normalized])
            ->exists();
    }

    public function updateOriginalName(File $file, string $newName): File
    {
        $file->forceFill(['original_name' => trim($newName)])->save();

        return $file->refresh()->load(['folder:id,name,department_id,parent_id', 'uploader:id,name']);
    }

    public function moveFile(
        File $file,
        int $newFolderId,
        string $newStorageKey,
        ?string $newThumbnailKey,
    ): File {
        $file->forceFill([
            'folder_id' => $newFolderId,
            'storage_key' => $newStorageKey,
            'thumbnail_key' => $newThumbnailKey,
        ])->save();

        return $file->refresh()->load(['folder:id,name,department_id,parent_id', 'uploader:id,name']);
    }

    public function softDeleteFiles(array $fileIds, ?int $deletedBy): int
    {
        if ($fileIds === []) {
            return 0;
        }

        $now = now();

        return File::query()
            ->whereIn('id', $fileIds)
            ->update([
                'deleted_at' => $now,
                'deleted_by' => $deletedBy,
                'deleted_with_parent' => false,
                'updated_at' => $now,
            ]);
    }

    public function updateStatus(int $id, string $status): ?File
    {
        $file = File::query()->find($id);

        if ($file === null) {
            return null;
        }

        $file->forceFill(['status' => $status])->save();

        return $file->refresh()->load(['folder:id,name,department_id,parent_id', 'uploader:id,name']);
    }

    public function hasInFlightUploadsInFolders(array $folderIds): bool
    {
        if ($folderIds === []) {
            return false;
        }

        return File::query()
            ->whereIn('folder_id', $folderIds)
            ->whereIn('status', [File::STATUS_PENDING, File::STATUS_UPLOADING])
            ->exists();
    }

    public function countFilesInFolders(array $folderIds): int
    {
        if ($folderIds === []) {
            return 0;
        }

        return File::query()
            ->whereIn('folder_id', $folderIds)
            ->count();
    }

    public function getUploadedFilesInFolders(array $folderIds): Collection
    {
        if ($folderIds === []) {
            return collect();
        }

        return File::query()
            ->whereIn('folder_id', $folderIds)
            ->where('status', File::STATUS_UPLOADED)
            ->orderBy('id')
            ->get();
    }

    public function getUploadedFilesInFoldersWithTrashed(array $folderIds): Collection
    {
        if ($folderIds === []) {
            return collect();
        }

        return File::withTrashed()
            ->whereIn('folder_id', $folderIds)
            ->where('status', File::STATUS_UPLOADED)
            ->orderBy('id')
            ->get();
    }

    public function updateStorageKey(int $fileId, string $newStorageKey): void
    {
        File::withTrashed()
            ->whereKey($fileId)
            ->update(['storage_key' => $newStorageKey]);
    }

    public function updateThumbnailKey(int $fileId, ?string $thumbnailKey): void
    {
        File::withTrashed()
            ->whereKey($fileId)
            ->update(['thumbnail_key' => $thumbnailKey]);
    }

    public function paginate(FileFilterDTO $filter): LengthAwarePaginator
    {
        return File::query()
            ->with(['folder:id,name,department_id,parent_id', 'uploader:id,name'])
            ->when(
                $filter->folderId !== null,
                static fn (Builder $query) => $query->where('folder_id', $filter->folderId)
            )
            ->when(
                $filter->departmentId !== null,
                static fn (Builder $query) => $query->whereHas(
                    'folder',
                    static fn (Builder $folderQuery) => $folderQuery->where('department_id', $filter->departmentId)
                )
            )
            ->when(
                $filter->accessibleDepartmentIds !== null,
                static fn (Builder $query) => $query->whereHas(
                    'folder',
                    static fn (Builder $folderQuery) => $folderQuery->where(
                        static fn (Builder $scope) => $scope->whereNull('department_id')
                            ->orWhereIn('department_id', $filter->accessibleDepartmentIds ?? [])
                    )
                )
            )
            ->when(
                $filter->status !== null,
                static fn (Builder $query) => $query->where('status', $filter->status)
            )
            ->when(
                $filter->extension !== null,
                static fn (Builder $query) => $query->where('extension', $filter->extension)
            )
            ->when(
                $filter->search !== null,
                static fn (Builder $query) => $query->where('original_name', 'like', '%'.$filter->search.'%')
            )
            ->latest('id')
            ->paginate($filter->perPage);
    }
}
