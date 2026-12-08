<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\CreateFolderDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\DuplicateFolderNameException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class CreateFolderAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws DuplicateFolderNameException
     * @throws ArchiveStorageException
     */
    public function execute(CreateFolderDTO $dto, ?User $actor = null): Folder
    {
        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        if ($dto->parentId === null && mb_strtolower($dto->name) === mb_strtolower($rootName)) {
            throw new DuplicateFolderNameException($dto->name);
        }

        if ($dto->parentId !== null) {
            $parent = $this->folderRepository->findById($dto->parentId);

            if ($parent === null) {
                throw new FolderNotFoundException('المجلد الأب المحدد غير موجود.');
            }
        } else {
            $parent = $rootFolder;
        }

        $parentId = (int) $parent->id;
        $departmentId = $dto->departmentId;

        if ($departmentId === null && $parent->department_id !== null) {
            $departmentId = (int) $parent->department_id;
        }

        $this->accessGuard->assertCanCreateFolder($actor, $parent, $departmentId);

        if ($this->folderRepository->existsSiblingWithName($dto->name, $parentId)) {
            throw new DuplicateFolderNameException($dto->name);
        }

        $parentChain = $this->folderRepository->resolveAncestorChain($parent);
        $ancestorNames = [...array_column($parentChain, 'name'), $dto->name];
        $s3Path = $this->cloudStorage->ensureFolderOnCloud($ancestorNames);

        $folder = $this->folderRepository->create([
            'name' => $dto->name,
            'department_id' => $departmentId,
            'parent_id' => $parentId,
            'created_by' => $actor?->id,
        ]);

        $folder->setAttribute('s3_path', $s3Path);

        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::CREATED->value,
            description: "تم إنشاء مجلد الأرشيف ({$folder->name}).",
            subject: $folder,
            causer: $actor,
            properties: array_filter([
                's3_path' => $s3Path,
                'parent_id' => $folder->parent_id,
                'department_id' => $folder->department_id,
            ], static fn (mixed $value): bool => $value !== null),
        ));

        return $folder;
    }
}
