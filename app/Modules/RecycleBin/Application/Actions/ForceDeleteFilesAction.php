<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\RecycleBin\Application\DTOs\ForceDeleteItemsDTO;
use App\Modules\RecycleBin\Domain\Exceptions\TrashedItemNotFoundException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Archive\Contracts\SharedLinkInvalidatorInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class ForceDeleteFilesAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
        private readonly ?SharedLinkInvalidatorInterface $sharedLinkInvalidator = null,
    ) {}

    /**
     * Permanently delete one or more trashed files from AWS S3 FIRST (including companion thumbnails),
     * then purge database records.
     *
     * @return array{deleted_count: int, file_ids: list<int>}
     *
     * @throws TrashedItemNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws ArchiveStorageException
     */
    public function execute(ForceDeleteItemsDTO $dto, ?User $actor = null): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $dto->ids)));

        /** @var list<File> $files */
        $files = [];
        $s3Keys = [];

        foreach ($uniqueIds as $fileId) {
            $file = $this->recycleBinRepository->findTrashedFileById($fileId);

            if ($file === null) {
                throw TrashedItemNotFoundException::file();
            }

            $this->accessGuard->assertCanManageFile($actor, $file);

            $files[] = $file;

            if (is_string($file->storage_key) && trim($file->storage_key) !== '') {
                $s3Keys[] = $file->storage_key;
            }

            if (is_string($file->thumbnail_key) && trim($file->thumbnail_key) !== '') {
                $s3Keys[] = $file->thumbnail_key;
            }
        }

        if ($this->cloudStorage->isCloudConfigured()) {
            $this->cloudStorage->deleteObjectsOnCloud($s3Keys);
        }

        $this->recycleBinRepository->forceDeleteFiles($uniqueIds);

        $this->sharedLinkInvalidator?->purgeForFiles($uniqueIds);

        $this->cacheInvalidator->clear();

        foreach ($files as $file) {
            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'recycle_bin',
                event: ActivityEvent::FORCE_DELETED->value,
                description: "تم الحذف النهائي للملف ({$file->original_name}) وتفريغ مساحته من AWS S3.",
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
            'deleted_count' => count($uniqueIds),
            'file_ids' => $uniqueIds,
        ];
    }
}
