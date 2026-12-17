<?php

namespace App\Modules\Archive\Presentation\Console;

use App\Models\File;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Infrastructure\Services\ArchiveImageThumbnailGenerator;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Console\Command;

class GenerateArchiveThumbnailsCommand extends Command
{
    protected $signature = 'archive:generate-thumbnails {--limit=200 : Maximum number of images to process in one run}';

    protected $description = 'Generate private WebP thumbnails on AWS S3 for uploaded archive images missing thumbnail_key';

    public function handle(
        FileRepositoryInterface $fileRepository,
        ArchiveCloudStorageInterface $cloudStorage,
        ArchiveImageThumbnailGenerator $thumbnailGenerator,
        ResponseCacheInvalidatorInterface $cacheInvalidator,
    ): int {
        if (! $cloudStorage->isCloudConfigured()) {
            $this->warn('Archive cloud storage is not configured.');

            return self::FAILURE;
        }

        $limit = max(1, (int) $this->option('limit'));

        $files = File::query()
            ->where('status', File::STATUS_UPLOADED)
            ->whereNull('thumbnail_key')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->filter(static fn (File $file): bool => ArchiveImageThumbnailGenerator::isThumbnailableImage(
                $file->extension,
                $file->mime_type
            ));

        if ($files->isEmpty()) {
            $this->info('No uploaded archive images need thumbnails.');

            return self::SUCCESS;
        }

        $generated = 0;
        $skipped = 0;

        foreach ($files as $file) {
            $rawBytes = $cloudStorage->getObjectContents($file->storage_key);

            if ($rawBytes === null || $rawBytes === '') {
                $skipped++;

                continue;
            }

            $webpBytes = $thumbnailGenerator->generateWebp($rawBytes);

            if ($webpBytes === null) {
                $skipped++;

                continue;
            }

            $thumbnailKey = $cloudStorage->generateThumbnailStorageKey($file->storage_key);
            $cloudStorage->putObjectContents($thumbnailKey, $webpBytes, 'image/webp');
            $fileRepository->updateThumbnailKey((int) $file->id, $thumbnailKey);
            $generated++;
            $this->line("Generated WebP thumbnail for #{$file->id} ({$file->original_name})");
        }

        if ($generated > 0) {
            $cacheInvalidator->clear();
        }

        $this->info("Done. Generated: {$generated}, Skipped: {$skipped}.");

        return self::SUCCESS;
    }
}
