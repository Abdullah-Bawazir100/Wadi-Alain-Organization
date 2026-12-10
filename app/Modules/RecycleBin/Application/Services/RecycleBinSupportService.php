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
 * Shared path enrichment, ancestor auto-restoration, conflict resolution,
 * and AWS S3 synchronization helpers for Recycle Bin operations.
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
            $oldChainNames = array_map(
                static fn (Folder $node): string => (string) $node->name,
                $this->recycleBinRepository->resolveAncestorModels($ancestor)
            );
            $oldS3Path = $this->cloudStorage->buildFolderS3Path($oldChainNames);

            $resolvedName = null;

            if ($this->folderRepository->existsSiblingWithName($oldName, $ancestorParentId, (int) $ancestor->id)) {
                $resolvedName = $this->resolveUniqueFolderName($oldName, $ancestorParentId, (int) $ancestor->id);
            }

            $restoredAncestor = $this->recycleBinRepository->restoreSingleFolderOnly($ancestor, $resolvedName);

            $newChain = $this->folderRepository->resolveAncestorChain($restoredAncestor);
            $newS3Path = $this->cloudStorage->buildFolderS3Path(array_column($newChain, 'name'));

            if ($this->cloudStorage->isCloudConfigured()) {
                $this->cloudStorage->ensureFolderOnCloud(array_column($newChain, 'name'));

                if ($resolvedName !== null && $oldS3Path !== $newS3Path) {
                    $subtreeIds = $this->folderRepository->collectSubtreeFolderIdsWithTrashed((int) $restoredAncestor->id);
                    $this->relocateFolderSubtreeObjectsOnS3($oldS3Path, $newS3Path, $subtreeIds, $ancestorParentId);
                }
            }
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

    /**
     * Move S3 files & companion thumbnails belonging to specific folder IDs from old prefix to new prefix,
     * cleaning the old S3 directory ONLY when no active sibling folder shares that S3 prefix.
     *
     * @param  list<int>  $folderIds
     */
    public function relocateFolderSubtreeObjectsOnS3(
        string $oldS3Path,
        string $newS3Path,
        array $folderIds,
        ?int $parentId,
    ): void {
        if (! $this->cloudStorage->isCloudConfigured()) {
            return;
        }

        $oldPrefix = rtrim($oldS3Path, '/').'/';
        $newPrefix = rtrim($newS3Path, '/').'/';

        if ($oldPrefix === $newPrefix) {
            return;
        }

        $files = $this->recycleBinRepository->getAllFilesInFoldersWithTrashed($folderIds);

        foreach ($files as $file) {
            if (! str_starts_with($file->storage_key, $oldPrefix)) {
                continue;
            }

            $relativeSuffix = substr($file->storage_key, strlen($oldPrefix));
            $newStorageKey = $newPrefix.$relativeSuffix;

            $this->cloudStorage->moveObjectOnCloud($file->storage_key, $newStorageKey);
            $this->fileRepository->updateStorageKey((int) $file->id, $newStorageKey);

            if (
                $file->thumbnail_key !== null
                && str_starts_with($file->thumbnail_key, $oldPrefix)
            ) {
                $thumbRelativeSuffix = substr($file->thumbnail_key, strlen($oldPrefix));
                $newThumbnailKey = $newPrefix.$thumbRelativeSuffix;

                $this->cloudStorage->moveObjectOnCloud($file->thumbnail_key, $newThumbnailKey);
                $this->fileRepository->updateThumbnailKey((int) $file->id, $newThumbnailKey);
            }
        }

        if (! $this->activeSiblingSharesS3Path($parentId, $oldS3Path)) {
            $this->cloudStorage->deleteDirectoryOnCloud($oldS3Path);
        }
    }

    public function activeSiblingSharesS3Path(?int $parentId, string $targetS3Path): bool
    {
        if ($parentId === null) {
            return false;
        }

        $parent = $this->recycleBinRepository->findFolderIncludingTrashed($parentId);

        if ($parent === null) {
            return false;
        }

        $parentChainNames = array_map(
            static fn (Folder $node): string => (string) $node->name,
            $this->recycleBinRepository->resolveAncestorModels($parent)
        );

        $activeSiblingNames = $this->recycleBinRepository->getActiveSiblingNames($parentId);

        foreach ($activeSiblingNames as $siblingName) {
            if ($this->cloudStorage->buildFolderS3Path([...$parentChainNames, $siblingName]) === $targetS3Path) {
                return true;
            }
        }

        return false;
    }
}
