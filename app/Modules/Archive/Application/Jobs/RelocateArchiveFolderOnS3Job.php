<?php

namespace App\Modules\Archive\Application\Jobs;

use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RelocateArchiveFolderOnS3Job implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * @param  list<int>  $subtreeFolderIds
     */
    public function __construct(
        public readonly string $oldS3Path,
        public readonly string $newS3Path,
        public readonly array $subtreeFolderIds,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(
        FolderRepositoryInterface $folderRepository,
        FileRepositoryInterface $fileRepository,
        ArchiveCloudStorageInterface $cloudStorage,
        ResponseCacheInvalidatorInterface $cacheInvalidator,
    ): void {
        if (! $cloudStorage->isCloudConfigured()) {
            return;
        }

        foreach ($this->subtreeFolderIds as $subtreeFolderId) {
            $subFolder = $folderRepository->findById($subtreeFolderId);

            if ($subFolder !== null) {
                $chain = $folderRepository->resolveAncestorChain($subFolder);
                $cloudStorage->ensureFolderOnCloud(array_column($chain, 'name'));
            }
        }

        $oldPrefix = rtrim($this->oldS3Path, '/').'/';
        $newPrefix = rtrim($this->newS3Path, '/').'/';

        if ($oldPrefix !== $newPrefix) {
            $files = $fileRepository->getUploadedFilesInFolders($this->subtreeFolderIds);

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

            $cloudStorage->deleteDirectoryOnCloud($this->oldS3Path);
        }

        $cacheInvalidator->clear();
    }
}
