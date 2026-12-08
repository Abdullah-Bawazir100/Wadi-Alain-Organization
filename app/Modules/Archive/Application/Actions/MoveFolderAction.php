<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\MoveFolderDTO;
use App\Modules\Archive\Application\Jobs\RelocateArchiveFolderOnS3Job;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\DuplicateFolderNameException;
use App\Modules\Archive\Domain\Exceptions\FolderHasPendingUploadsException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\InvalidFolderMoveTargetException;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class MoveFolderAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @throws FolderNotFoundException
     * @throws ProtectedArchiveFolderException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws InvalidFolderMoveTargetException
     * @throws DuplicateFolderNameException
     * @throws FolderHasPendingUploadsException
     * @throws ArchiveStorageException
     */
    public function execute(MoveFolderDTO $dto, ?User $actor = null): Folder
    {
        $folder = $this->folderRepository->findById($dto->folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        if ($folder->parent_id === null || (int) $folder->id === (int) $rootFolder->id) {
            throw ProtectedArchiveFolderException::rootFolder();
        }

        if ((int) $folder->parent_id === (int) $rootFolder->id && $folder->department_id !== null) {
            throw ProtectedArchiveFolderException::departmentFolder((string) $folder->name);
        }

        if ($dto->targetParentId === null) {
            $targetParent = $rootFolder;
        } else {
            $targetParent = $this->folderRepository->findById($dto->targetParentId);

            if ($targetParent === null) {
                throw new FolderNotFoundException('المجلد الهدف المحدد غير موجود.');
            }
        }

        $this->accessGuard->assertCanMoveFolder($actor, $folder, $targetParent, $rootFolder);

        if ((int) $folder->parent_id === (int) $targetParent->id) {
            throw InvalidFolderMoveTargetException::alreadyInSameParent();
        }

        $subtreeFolderIds = $this->folderRepository->collectSubtreeFolderIds((int) $folder->id);

        if (in_array((int) $targetParent->id, $subtreeFolderIds, true)) {
            throw InvalidFolderMoveTargetException::intoSelfOrDescendant();
        }

        if ($this->folderRepository->existsSiblingWithName((string) $folder->name, (int) $targetParent->id)) {
            throw new DuplicateFolderNameException((string) $folder->name);
        }

        if ($this->fileRepository->hasInFlightUploadsInFolders($subtreeFolderIds)) {
            throw new FolderHasPendingUploadsException;
        }

        $oldParentId = $folder->parent_id !== null ? (int) $folder->parent_id : null;
        $oldDepartmentId = $folder->department_id !== null ? (int) $folder->department_id : null;
        $oldChain = $this->folderRepository->resolveAncestorChain($folder);
        $oldS3Path = $this->cloudStorage->buildFolderS3Path(array_column($oldChain, 'name'));

        $newDepartmentId = $targetParent->department_id !== null
            ? (int) $targetParent->department_id
            : null;

        $movedFolder = $this->folderRepository->moveSubtree(
            folder: $folder,
            newParentId: (int) $targetParent->id,
            newDepartmentId: $newDepartmentId,
            subtreeFolderIds: $subtreeFolderIds,
        );

        $newChain = $this->folderRepository->resolveAncestorChain($movedFolder);
        $newS3Path = $this->cloudStorage->buildFolderS3Path(array_column($newChain, 'name'));

        $movedFolder->setAttribute('s3_path', $newS3Path);
        $movedFolder->setAttribute('breadcrumbs', $newChain);

        $hasUploadedFiles = $this->fileRepository->getUploadedFilesInFolders($subtreeFolderIds)->isNotEmpty();

        if (! $hasUploadedFiles) {
            // Empty folder tree: create new folder path(s) and delete old empty folder path immediately on S3
            $this->relocateEmptyFolderSubtreeNow($oldS3Path, $newS3Path, $subtreeFolderIds);
        } else {
            // Folder contains uploaded files: create destination folder immediately and relocate files in background queue
            if ($this->cloudStorage->isCloudConfigured()) {
                $this->cloudStorage->ensureFolderOnCloud(array_column($newChain, 'name'));
            }

            RelocateArchiveFolderOnS3Job::dispatch(
                oldS3Path: $oldS3Path,
                newS3Path: $newS3Path,
                subtreeFolderIds: $subtreeFolderIds,
            )->onQueue($this->resolveQueueName());
        }

        $this->cacheInvalidator->clear();

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::UPDATED->value,
            description: "تم نقل مجلد الأرشيف ({$movedFolder->name}) إلى ({$targetParent->name}).",
            subject: $movedFolder,
            causer: $actor,
            properties: [
                'old_parent_id' => $oldParentId,
                'new_parent_id' => (int) $targetParent->id,
                'old_department_id' => $oldDepartmentId,
                'new_department_id' => $newDepartmentId,
                'old_s3_path' => $oldS3Path,
                'new_s3_path' => $newS3Path,
            ],
        ));

        return $movedFolder;
    }

    /**
     * @param  list<int>  $subtreeFolderIds
     */
    private function relocateEmptyFolderSubtreeNow(string $oldS3Path, string $newS3Path, array $subtreeFolderIds): void
    {
        if (! $this->cloudStorage->isCloudConfigured()) {
            return;
        }

        foreach ($subtreeFolderIds as $subtreeFolderId) {
            $subFolder = $this->folderRepository->findById($subtreeFolderId);

            if ($subFolder !== null) {
                $chain = $this->folderRepository->resolveAncestorChain($subFolder);
                $this->cloudStorage->ensureFolderOnCloud(array_column($chain, 'name'));
            }
        }

        if (rtrim($oldS3Path, '/') !== rtrim($newS3Path, '/')) {
            $this->cloudStorage->deleteDirectoryOnCloud($oldS3Path);
        }
    }

    private function resolveQueueName(): string
    {
        if (function_exists('app') && app()->bound('config')) {
            return (string) config('filesystems.archive_upload_queue', 'default');
        }

        return 'default';
    }
}
