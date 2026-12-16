<?php

namespace App\Modules\Archive\Application\Services;

use App\Models\File;
use App\Models\Folder;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;

/**
 * Attaches `breadcrumbs`, `path` (and optional `s3_path` / `folder_path`) attributes
 * to Folder and File collections in a single batch query pass.
 */
class ArchivePathResolver
{
    /**
     * @param  iterable<int, Folder>  $folders
     */
    public function attachFolderPaths(
        iterable $folders,
        FolderRepositoryInterface $folderRepository,
        ?ArchiveCloudStorageInterface $cloudStorage = null,
    ): void {
        $folderList = [];
        $parentIds = [];

        foreach ($folders as $folder) {
            if (! $folder instanceof Folder) {
                continue;
            }

            $folderList[] = $folder;

            if ($folder->parent_id !== null) {
                $parentIds[] = (int) $folder->parent_id;
            }
        }

        if ($folderList === []) {
            return;
        }

        $parentChains = $parentIds !== []
            ? $folderRepository->resolveAncestorChainsByIds($parentIds)
            : [];

        foreach ($folderList as $folder) {
            $parentId = $folder->parent_id !== null ? (int) $folder->parent_id : null;
            $breadcrumbs = $parentId !== null ? ($parentChains[$parentId] ?? []) : [];
            $breadcrumbs[] = [
                'id' => (int) $folder->id,
                'name' => (string) $folder->name,
            ];

            $names = array_column($breadcrumbs, 'name');
            $folder->setAttribute('breadcrumbs', $breadcrumbs);
            $folder->setAttribute('path', implode('/', $names));

            if ($cloudStorage !== null) {
                $folder->setAttribute('s3_path', $cloudStorage->buildFolderS3Path($names));
            }
        }
    }

    /**
     * @param  iterable<int, File>  $files
     */
    public function attachFilePaths(
        iterable $files,
        FolderRepositoryInterface $folderRepository,
    ): void {
        $fileList = [];
        $folderIds = [];

        foreach ($files as $file) {
            if (! $file instanceof File) {
                continue;
            }

            $fileList[] = $file;

            if ((int) $file->folder_id > 0) {
                $folderIds[] = (int) $file->folder_id;
            }
        }

        if ($fileList === []) {
            return;
        }

        $chainsByFolderId = $folderIds !== []
            ? $folderRepository->resolveAncestorChainsByIds($folderIds)
            : [];

        foreach ($fileList as $file) {
            $breadcrumbs = $chainsByFolderId[(int) $file->folder_id] ?? [];
            $folderPath = implode('/', array_column($breadcrumbs, 'name'));
            $filePath = $folderPath !== ''
                ? "{$folderPath}/{$file->original_name}"
                : (string) $file->original_name;

            $file->setAttribute('breadcrumbs', $breadcrumbs);
            $file->setAttribute('folder_path', $folderPath !== '' ? $folderPath : null);
            $file->setAttribute('path', $filePath);
        }
    }
}
