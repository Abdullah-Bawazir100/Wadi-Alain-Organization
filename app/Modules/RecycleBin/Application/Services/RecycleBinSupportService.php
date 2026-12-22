<?php

namespace App\Modules\RecycleBin\Application\Services;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\RecycleBin\Domain\Exceptions\RestoreConflictException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;

/**
 * Shared path enrichment, ancestor auto-restoration, and conflict resolution helpers
 * for Recycle Bin operations.
 */
class RecycleBinSupportService
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
    ) {}

    public function attachFolderMetadata(Folder $folder, bool $recursive = false): void
    {
        $ancestors = $this->recycleBinRepository->resolveAncestorModels($folder);
        $breadcrumbs = array_map(
            static fn (Folder $ancestor): array => [
                'id' => (int) $ancestor->id,
                'name' => (string) $ancestor->name,
            ],
            $ancestors
        );

        $names = array_column($breadcrumbs, 'name');
        $folder->setAttribute('breadcrumbs', $breadcrumbs);
        $folder->setAttribute('original_path', implode('/', $names));
        $folder->setAttribute('s3_path', $this->cloudStorage->buildFolderS3Path($names));

        if (! $recursive) {
            return;
        }

        if ($folder->relationLoaded('childrenRecursiveWithTrashed')) {
            foreach ($folder->childrenRecursiveWithTrashed as $child) {
                if ($child instanceof Folder) {
                    $this->attachFolderMetadata($child, recursive: true);
                }
            }
        }

        if ($folder->relationLoaded('filesWithTrashed')) {
            foreach ($folder->filesWithTrashed as $file) {
                if ($file instanceof File) {
                    $this->attachFileMetadata($file);
                }
            }
        }
    }

    public function attachFileMetadata(File $file): void
    {
        $folder = $file->relationLoaded('folder')
            ? $file->folder
            : $this->recycleBinRepository->findFolderIncludingTrashed((int) $file->folder_id);

        if ($folder === null) {
            $file->setAttribute('breadcrumbs', []);
            $file->setAttribute('original_path', (string) $file->original_name);

            return;
        }

        $ancestors = $this->recycleBinRepository->resolveAncestorModels($folder);
        $breadcrumbs = array_map(
            static fn (Folder $ancestor): array => [
                'id' => (int) $ancestor->id,
                'name' => (string) $ancestor->name,
            ],
            $ancestors
        );

        $names = array_column($breadcrumbs, 'name');
        $file->setAttribute('breadcrumbs', $breadcrumbs);
        $file->setAttribute('original_path', implode('/', [...$names, (string) $file->original_name]));
    }

    public function isTrashedFolder(Folder $folder): bool
    {
        return ($folder->getAttributes()['deleted_at'] ?? null) !== null;
    }

    /**
     * Validate and restore any soft-deleted ancestor folders above `$startingFolder`
     * so restored files/subfolders always return to a live, navigable hierarchy.
     *
     * @throws RestoreConflictException
     */
    public function restoreTrashedAncestors(?int $parentId, string $onConflict, ?User $actor = null): void
    {
        if ($parentId === null) {
            return;
        }

        $nearestParent = $this->recycleBinRepository->findFolderIncludingTrashed($parentId);

        if ($nearestParent === null) {
            return;
        }

        $ancestors = $this->recycleBinRepository->resolveAncestorModels($nearestParent);

        // Pre-validate all trashed ancestors when conflict strategy is fail-fast.
        if ($onConflict !== 'rename') {
            foreach ($ancestors as $ancestor) {
                if (! $this->isTrashedFolder($ancestor)) {
                    continue;
                }

                $ancestorParentId = $ancestor->parent_id !== null ? (int) $ancestor->parent_id : null;

                if ($this->folderRepository->existsSiblingWithName((string) $ancestor->name, $ancestorParentId, (int) $ancestor->id)) {
                    throw RestoreConflictException::duplicateFolderName((string) $ancestor->name);
                }
            }
        }

        foreach ($ancestors as $ancestor) {
            if (! $this->isTrashedFolder($ancestor)) {
                continue;
            }

            $ancestorParentId = $ancestor->parent_id !== null ? (int) $ancestor->parent_id : null;
            $oldName = (string) $ancestor->name;

            $resolvedName = null;

            if ($this->folderRepository->existsSiblingWithName($oldName, $ancestorParentId, (int) $ancestor->id)) {
                $resolvedName = $this->resolveUniqueFolderName($oldName, $ancestorParentId, (int) $ancestor->id);
            }

            $this->recycleBinRepository->restoreSingleFolderOnly($ancestor, $resolvedName);
        }
    }

    public function resolveUniqueFolderName(string $baseName, ?int $parentId, ?int $excludeFolderId = null): string
    {
        $suffix = 1;

        do {
            $candidate = $suffix === 1
                ? "{$baseName} (مستعاد)"
                : "{$baseName} (مستعاد {$suffix})";
            $suffix++;
        } while ($this->folderRepository->existsSiblingWithName($candidate, $parentId, $excludeFolderId));

        return $candidate;
    }

    public function resolveUniqueFileName(string $originalName, int $folderId, ?int $excludeFileId = null): string
    {
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $hasExtension = $extension !== '' && strlen($originalName) > (strlen($extension) + 1);
        $stem = $hasExtension
            ? substr($originalName, 0, -(strlen($extension) + 1))
            : $originalName;

        $suffix = 1;

        do {
            $label = $suffix === 1 ? 'مستعاد' : "مستعاد {$suffix}";
            $candidate = $hasExtension
                ? "{$stem} ({$label}).{$extension}"
                : "{$originalName} ({$label})";
            $suffix++;
        } while ($this->fileRepository->existsWithNameInFolder($candidate, $folderId, $excludeFileId));

        return $candidate;
    }
}
