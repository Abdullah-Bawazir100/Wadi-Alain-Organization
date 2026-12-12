<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\SoftDeleteFilesDTO;
use App\Modules\Archive\Domain\Exceptions\FileNotFoundException;
use App\Modules\Archive\Domain\Exceptions\FileOperationConflictException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Archive\Contracts\SharedLinkInvalidatorInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class SoftDeleteFilesAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
        private readonly ?SharedLinkInvalidatorInterface $sharedLinkInvalidator = null,
    ) {}

    /**
     * Move one or more archive files into the Recycle Bin without deleting from AWS S3.
     *
     * @return array{deleted_count: int, file_ids: list<int>}
     *
     * @throws FileNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws FileOperationConflictException
     */
    public function execute(SoftDeleteFilesDTO $dto, ?User $actor = null): array
    {
        $uniqueFileIds = array_values(array_unique(array_map('intval', $dto->fileIds)));
        /** @var list<File> $files */
        $files = [];

        foreach ($uniqueFileIds as $fileId) {
            $file = $this->fileRepository->findById($fileId);

            if ($file === null) {
                throw new FileNotFoundException;
            }

            $this->accessGuard->assertCanDeleteFile($actor, $file);

            if (in_array($file->status, [File::STATUS_PENDING, File::STATUS_UPLOADING], true)) {
                throw FileOperationConflictException::inFlightUpload((string) $file->original_name);
            }

            $files[] = $file;
        }

        $deletedCount = $this->fileRepository->softDeleteFiles($uniqueFileIds, $actor?->id);

        $this->sharedLinkInvalidator?->revokeForFiles($uniqueFileIds, $actor?->id);

        $this->cacheInvalidator->clear();

        foreach ($files as $file) {
            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'archive',
                event: ActivityEvent::DELETED->value,
                description: "تم نقل ملف الأرشيف ({$file->original_name}) إلى سلة المحذوفات.",
                subject: $file,
                causer: $actor,
                properties: [
                    'file_id' => $file->id,
                    'folder_id' => $file->folder_id,
                    'storage_key' => $file->storage_key,
                ],
            ));
        }

        return [
            'deleted_count' => $deletedCount,
            'file_ids' => $uniqueFileIds,
        ];
    }
}
