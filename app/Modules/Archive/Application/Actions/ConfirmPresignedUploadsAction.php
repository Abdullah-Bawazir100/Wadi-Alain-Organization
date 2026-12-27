<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\ConfirmArchiveFileItemDTO;
use App\Modules\Archive\Application\DTOs\ConfirmArchiveUploadsDTO;
use App\Modules\Archive\Application\Jobs\GenerateArchiveFileThumbnailJob;
use App\Modules\Archive\Application\Services\ArchivePresignTicketStore;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveObjectNotUploadedException;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\DuplicateArchiveStorageKeyException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\InvalidArchiveStorageKeyException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Archive\Infrastructure\Services\ArchiveImageThumbnailGenerator;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConfirmPresignedUploadsAction
{
    private const MAX_FILE_SIZE_BYTES = 52428800; // 50 MB

    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
        private readonly ArchivePresignTicketStore $presignTicketStore = new ArchivePresignTicketStore,
    ) {}

    /**
     * Verify each uploaded object on AWS S3 (prefix ownership, existence, actual size)
     * before persisting the archive file records in the database.
     *
     * @return Collection<int, File>
     *
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws InvalidArchiveStorageKeyException
     * @throws DuplicateArchiveStorageKeyException
     * @throws ArchiveObjectNotUploadedException
     * @throws ArchiveStorageException
     */
    public function execute(ConfirmArchiveUploadsDTO $dto, ?User $actor = null): Collection
    {
        $folder = $this->folderRepository->findById($dto->folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $this->accessGuard->assertCanAccessFolder($actor, $folder);

        $bucket = $this->cloudStorage->bucketName();

        $validatedPayloads = $this->verifyAllItems($dto->files, (int) $folder->id);

        $persist = function () use ($validatedPayloads, $bucket, $folder, $actor): Collection {
            $savedFiles = collect();

            foreach ($validatedPayloads as $payload) {
                $attributes = [
                    'original_name' => $payload['original_name'],
                    'storage_key' => $payload['storage_key'],
                    'bucket' => $bucket,
                    'mime_type' => $payload['mime_type'],
                    'extension' => $payload['extension'],
                    'status' => File::STATUS_UPLOADED,
                    'size' => $payload['size'],
                    'folder_id' => (int) $folder->id,
                    'uploaded_by' => $actor?->id,
                ];

                if ($payload['thumbnail_key'] !== null) {
                    $attributes['thumbnail_key'] = $payload['thumbnail_key'];
                }

                $created = $this->fileRepository->create($attributes);

                $savedFiles->push($this->fileRepository->findById((int) $created->id) ?? $created);
            }

            return $savedFiles;
        };

        $createdFiles = (function_exists('app') && app()->bound('db'))
            ? DB::transaction($persist)
            : $persist();

        foreach ($validatedPayloads as $payload) {
            $this->presignTicketStore->consume($payload['storage_key']);
        }

        $this->cacheInvalidator->clear();

        foreach ($createdFiles as $file) {
            if (
                $file->thumbnail_key === null
                && ArchiveImageThumbnailGenerator::isThumbnailableImage($file->extension, $file->mime_type)
                && function_exists('app')
                && app()->bound('queue')
            ) {
                GenerateArchiveFileThumbnailJob::dispatch((int) $file->id)
                    ->onQueue((string) config('filesystems.archive_upload_queue', 'default'));
            }

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'archive',
                event: ActivityEvent::ARCHIVED->value,
                description: "تمت أرشفة الملف ({$file->original_name}).",
                subject: $file,
                causer: $actor,
                properties: [
                    'file_id' => $file->id,
                    'folder_id' => $file->folder_id,
                    'storage_key' => $file->storage_key,
                    'bucket' => $file->bucket,
                    'size' => $file->size,
                    'mime_type' => $file->mime_type,
                ],
            ));
        }

        return $createdFiles;
    }

    /**
     * @param  list<ConfirmArchiveFileItemDTO>  $items
     * @return list<array{
     *     original_name: string,
     *     storage_key: string,
     *     thumbnail_key: string|null,
     *     extension: string|null,
     *     mime_type: string|null,
     *     size: int
     * }>
     */
    private function verifyAllItems(array $items, int $folderId): array
    {
        $seenKeys = [];
        $prepared = [];
        $keysToInspect = [];

        foreach ($items as $item) {
            $storageKey = ltrim(trim($item->storageKey), '/');

            if (
                $storageKey === ''
                || str_contains($storageKey, '\\')
                || str_contains($storageKey, '..')
            ) {
                throw new InvalidArchiveStorageKeyException;
            }

            if (isset($seenKeys[$storageKey])) {
                throw new DuplicateArchiveStorageKeyException('لا يمكن إرسال نفس مفتاح التخزين storage_key أكثر من مرة في نفس الطلب.');
            }

            $seenKeys[$storageKey] = true;

            if ($this->fileRepository->existsByStorageKey($storageKey)) {
                throw new DuplicateArchiveStorageKeyException;
            }

            $ticket = $this->presignTicketStore->find($storageKey);

            if ($ticket === null || (int) $ticket['folder_id'] !== $folderId) {
                throw new InvalidArchiveStorageKeyException;
            }

            $candidateThumbnailKey = $this->normalizeCandidateThumbnailKey($item->thumbnailKey, $ticket['thumbnail_key']);
            $keysToInspect[] = $storageKey;

            if ($candidateThumbnailKey !== null) {
                $keysToInspect[] = $candidateThumbnailKey;
            }

            $prepared[] = [
                'item' => $item,
                'storage_key' => $storageKey,
                'thumbnail_key' => $candidateThumbnailKey,
            ];
        }

        $inspectedObjects = $this->cloudStorage->inspectCloudObjects(array_values(array_unique($keysToInspect)));
        $verified = [];

        foreach ($prepared as $entry) {
            /** @var ConfirmArchiveFileItemDTO $item */
            $item = $entry['item'];
            $storageKey = $entry['storage_key'];
            $objectInfo = $inspectedObjects[$storageKey] ?? ['exists' => false, 'size' => 0, 'mime_type' => null];

            if (! ($objectInfo['exists'] ?? false)) {
                throw new ArchiveObjectNotUploadedException(
                    "الملف ({$item->originalName}) غير موجود على AWS S3 أو لم يكتمل رفعه بعد."
                );
            }

            $actualSize = (int) ($objectInfo['size'] ?? 0);

            if ($actualSize <= 0) {
                throw new ArchiveObjectNotUploadedException(
                    "حجم الملف ({$item->originalName}) على AWS S3 غير صالح."
                );
            }

            if ($actualSize > self::MAX_FILE_SIZE_BYTES) {
                try {
                    $this->cloudStorage->deleteObjectOnCloud($storageKey);

                    if ($entry['thumbnail_key'] !== null) {
                        $this->cloudStorage->deleteObjectOnCloud($entry['thumbnail_key']);
                    }
                } catch (\Throwable) {
                    // Best-effort cleanup of oversized uploaded objects
                }

                $this->presignTicketStore->consume($storageKey);

                throw new ArchiveObjectNotUploadedException(
                    "حجم الملف ({$item->originalName}) على AWS S3 يتجاوز الحد الأقصى المسموح (50 ميجابايت)."
                );
            }

            $cleanExt = strtolower((string) pathinfo($item->originalName, PATHINFO_EXTENSION));
            $cloudMime = isset($objectInfo['mime_type']) && is_string($objectInfo['mime_type']) && trim($objectInfo['mime_type']) !== ''
                ? trim($objectInfo['mime_type'])
                : null;
            $clientMime = ($item->mimeType !== null && trim($item->mimeType) !== '')
                ? trim($item->mimeType)
                : null;
            $mimeType = $cloudMime ?? $clientMime;

            $candidateThumb = $entry['thumbnail_key'];
            $thumbnailKey = ($candidateThumb !== null && ($inspectedObjects[$candidateThumb]['exists'] ?? false))
                ? $candidateThumb
                : null;

            $verified[] = [
                'original_name' => $item->originalName,
                'storage_key' => $storageKey,
                'thumbnail_key' => $thumbnailKey,
                'extension' => $cleanExt !== '' ? $cleanExt : null,
                'mime_type' => $mimeType,
                'size' => $actualSize,
            ];
        }

        return $verified;
    }

    private function normalizeCandidateThumbnailKey(?string $rawThumbnailKey, ?string $expectedThumbnailKey): ?string
    {
        if ($rawThumbnailKey === null || $expectedThumbnailKey === null) {
            return null;
        }

        $thumbnailKey = ltrim(trim($rawThumbnailKey), '/');

        if (
            $thumbnailKey === ''
            || str_contains($thumbnailKey, '\\')
            || str_contains($thumbnailKey, '..')
            || $thumbnailKey !== $expectedThumbnailKey
        ) {
            return null;
        }

        return $thumbnailKey;
    }
}
