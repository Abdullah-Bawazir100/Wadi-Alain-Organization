<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\UpdateFolderDTO;
use App\Modules\Archive\Application\Jobs\RelocateArchiveFolderOnS3Job;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\DuplicateFolderNameException;
use App\Modules\Archive\Domain\Exceptions\FolderHasPendingUploadsException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class UpdateFolderAction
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
     * @throws DuplicateFolderNameException
     * @throws FolderHasPendingUploadsException
     * @throws ArchiveStorageException
     */
    public function execute(UpdateFolderDTO $dto, ?User $actor = null): Folder
    {
        $folder = $this->folderRepository->findById($dto->folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        $this->accessGuard->assertCanUpdateFolder($actor, $folder, $rootFolder);

        $newName = trim($dto->name);
        $oldName = (string) $folder->name;

        if ($newName === $oldName) {
            $chain = $this->folderRepository->resolveAncestorChain($folder);
            $s3Path = $this->cloudStorage->buildFolderS3Path(array_column($chain, 'name'));
            $folder->load(['childrenRecursive']);
            $folder->setAttribute('s3_path', $s3Path);
            $folder->setAttribute('breadcrumbs', $chain);

            return $folder;
        }

        $parentId = $folder->parent_id !== null ? (int) $folder->parent_id : null;

        if ($this->folderRepository->existsSiblingWithName($newName, $parentId, (int) $folder->id)) {
            throw new DuplicateFolderNameException($newName);
        }

        $subtreeFolderIds = $this->folderRepository->collectSubtreeFolderIds((int) $folder->id);

        if ($this->fileRepository->hasInFlightUploadsInFolders($subtreeFolderIds)) {
            throw new FolderHasPendingUploadsException(
                'لا يمكن تعديل اسم المجلد حالياً لوجود ملفات قيد الرفع بداخله. يرجى الانتظار حتى يكتمل رفعها.'
            );
        }

        $oldChain = $this->folderRepository->resolveAncestorChain($folder);
        $oldS3Path = $this->cloudStorage->buildFolderS3Path(array_column($oldChain, 'name'));

        $updatedFolder = $this->folderRepository->updateName($folder, $newName);

        $newChain = $this->folderRepository->resolveAncestorChain($updatedFolder);
        $newS3Path = $this->cloudStorage->buildFolderS3Path(array_column($newChain, 'name'));

        $updatedFolder->setAttribute('s3_path', $newS3Path);
        $updatedFolder->setAttribute('breadcrumbs', $newChain);

        $hasUploadedFiles = $this->fileRepository->getUploadedFilesInFolders($subtreeFolderIds)->isNotEmpty();

        if (! $hasUploadedFiles) {
            $this->relocateEmptyFolderSubtreeNow($oldS3Path, $newS3Path, $subtreeFolderIds);
        } else {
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
            description: "تم تحديث اسم مجلد الأرشيف من ({$oldName}) إلى ({$updatedFolder->name}).",
            subject: $updatedFolder,
            causer: $actor,
            properties: [
                'old_name' => $oldName,
                'new_name' => $updatedFolder->name,
                'old_s3_path' => $oldS3Path,
                'new_s3_path' => $newS3Path,
            ],
        ));

        return $updatedFolder;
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
