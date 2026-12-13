<?php

namespace App\Modules\Archive\Application\Services;

use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;

/**
 * Synchronously relocates a folder subtree (nested folders, active and trashed uploaded files,
 * and companion thumbnails) on AWS S3 and keeps database storage keys aligned whenever
 * a folder or department is moved or renamed.
 */
class ArchiveFolderSubtreeRelocator
{
    /**
     * @param  list<int>  $subtreeFolderIds
     */
    public function relocate(
        FolderRepositoryInterface $folderRepository,
        FileRepositoryInterface $fileRepository,
        ArchiveCloudStorageInterface $cloudStorage,
        string $oldS3Path,
        string $newS3Path,
        array $subtreeFolderIds,
    ): void {
        if (! $cloudStorage->isCloudConfigured()) {
            return;
        }

        foreach ($subtreeFolderIds as $subtreeFolderId) {
            $subFolder = $folderRepository->findById($subtreeFolderId);

            if ($subFolder !== null) {
                $chain = $folderRepository->resolveAncestorChain($subFolder);
                $cloudStorage->ensureFolderOnCloud(array_column($chain, 'name'));
            }
        }

        $oldPrefix = rtrim($oldS3Path, '/').'/';
        $newPrefix = rtrim($newS3Path, '/').'/';

        if ($oldPrefix === $newPrefix) {
            return;
        }

        // Include soft-deleted subfolders & files inside the relocated tree so Recycle Bin objects
        // are moved cleanly on AWS S3 before deleting the old directory prefix.
        $allFolderIds = $subtreeFolderIds;

        if ($subtreeFolderIds !== []) {
            $allFolderIds = array_values(array_unique([
                ...$subtreeFolderIds,
                ...$folderRepository->collectSubtreeFolderIdsWithTrashed($subtreeFolderIds[0]),
            ]));
        }

        $files = $fileRepository->getUploadedFilesInFoldersWithTrashed($allFolderIds);

        foreach ($files as $file) {
            if (! str_starts_with($file->storage_key, $oldPrefix)) {
                continue;
            }

            $relativeSuffix = substr($file->storage_key, strlen($oldPrefix));
            $newStorageKey = $newPrefix.$relativeSuffix;

            $cloudStorage->moveObjectOnCloud($file->storage_key, $newStorageKey);
            $fileRepository->updateStorageKey((int) $file->id, $newStorageKey);

            if (
                $file->thumbnail_key !== null
                && str_starts_with($file->thumbnail_key, $oldPrefix)
            ) {
                $thumbRelativeSuffix = substr($file->thumbnail_key, strlen($oldPrefix));
                $newThumbnailKey = $newPrefix.$thumbRelativeSuffix;

                $cloudStorage->moveObjectOnCloud($file->thumbnail_key, $newThumbnailKey);
                $fileRepository->updateThumbnailKey((int) $file->id, $newThumbnailKey);
            }
        }

        $cloudStorage->deleteDirectoryOnCloud($oldS3Path);
    }
}
