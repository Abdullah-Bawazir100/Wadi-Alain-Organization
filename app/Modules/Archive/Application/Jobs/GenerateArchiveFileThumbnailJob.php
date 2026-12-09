<?php

namespace App\Modules\Archive\Application\Jobs;

use App\Models\File;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Infrastructure\Services\ArchiveImageThumbnailGenerator;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateArchiveFileThumbnailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public readonly int $fileId,
    ) {}

    public function handle(
        FileRepositoryInterface $fileRepository,
        ArchiveCloudStorageInterface $cloudStorage,
        ArchiveImageThumbnailGenerator $thumbnailGenerator,
        ResponseCacheInvalidatorInterface $cacheInvalidator,
    ): void {
        if (! $cloudStorage->isCloudConfigured()) {
            return;
        }

        $file = $fileRepository->findById($this->fileId);

        if (
            $file === null
            || $file->status !== File::STATUS_UPLOADED
            || ($file->thumbnail_key !== null && trim($file->thumbnail_key) !== '')
        ) {
            return;
        }

        if (! ArchiveImageThumbnailGenerator::isThumbnailableImage($file->extension, $file->mime_type)) {
            return;
        }

        $rawBytes = $cloudStorage->getObjectContents($file->storage_key);

        if ($rawBytes === null || $rawBytes === '') {
            return;
        }

        $webpBytes = $thumbnailGenerator->generateWebp($rawBytes);

        if ($webpBytes === null) {
            return;
        }

        $thumbnailKey = $cloudStorage->generateThumbnailStorageKey($file->storage_key);
        $cloudStorage->putObjectContents($thumbnailKey, $webpBytes, 'image/webp');
        $fileRepository->updateThumbnailKey((int) $file->id, $thumbnailKey);
        $cacheInvalidator->clear();
    }
}
