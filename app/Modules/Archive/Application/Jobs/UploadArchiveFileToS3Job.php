<?php

namespace App\Modules\Archive\Application\Jobs;

use App\Models\File;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class UploadArchiveFileToS3Job implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    public function __construct(
        public readonly int $fileId,
        public readonly string $stagedPath,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(
        FileRepositoryInterface $fileRepository,
        ArchiveCloudStorageInterface $cloudStorage,
        ActivityLoggerInterface $activityLogger,
        ResponseCacheInvalidatorInterface $cacheInvalidator,
    ): void {
        $file = $fileRepository->findById($this->fileId);

        if ($file === null) {
            $cloudStorage->deleteStagedFile($this->stagedPath);

            return;
        }

        $fileRepository->updateStatus($this->fileId, File::STATUS_UPLOADING);

        $cloudStorage->uploadStagedFileToCloud(
            stagedPath: $this->stagedPath,
            targetStorageKey: $file->storage_key,
            mimeType: $file->mime_type,
        );

        $updatedFile = $fileRepository->updateStatus($this->fileId, File::STATUS_UPLOADED) ?? $file;
        $cloudStorage->deleteStagedFile($this->stagedPath);
        $cacheInvalidator->clear();

        $activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::ARCHIVED->value,
            description: "تم رفع وأرشفة الملف ({$updatedFile->original_name}).",
            subject: $updatedFile,
            causer: $updatedFile->uploader,
            properties: [
                'folder_id' => $updatedFile->folder_id,
                'storage_key' => $updatedFile->storage_key,
                'bucket' => $updatedFile->bucket,
                'size' => $updatedFile->size,
            ],
        ));
    }

    public function failed(?Throwable $exception = null): void
    {
        Log::error('Archive S3 upload job failed permanently.', [
            'file_id' => $this->fileId,
            'staged_path' => $this->stagedPath,
            'error' => $exception?->getMessage(),
        ]);

        if (! function_exists('app')) {
            return;
        }

        if (app()->bound(FileRepositoryInterface::class)) {
            app(FileRepositoryInterface::class)->updateStatus($this->fileId, File::STATUS_FAILED);
        }

        if (app()->bound(ArchiveCloudStorageInterface::class)) {
            app(ArchiveCloudStorageInterface::class)->deleteStagedFile($this->stagedPath);
        }

        if (app()->bound(ResponseCacheInvalidatorInterface::class)) {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        }
    }
}
