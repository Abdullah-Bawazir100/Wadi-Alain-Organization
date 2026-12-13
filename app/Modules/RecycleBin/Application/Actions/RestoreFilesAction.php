<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\RecycleBin\Application\DTOs\RestoreFilesDTO;
use App\Modules\RecycleBin\Application\Services\RecycleBinSupportService;
use App\Modules\RecycleBin\Domain\Exceptions\RestoreConflictException;
use App\Modules\RecycleBin\Domain\Exceptions\TrashedItemNotFoundException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class RestoreFilesAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly RecycleBinSupportService $support,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
    ) {}

    /**
     * Restore one or more trashed files to their original folder, auto-restoring any
     * trashed ancestor folders and preserving AWS S3 object consistency.
     *
     * @return array{
     *     restored_count: int,
     *     files: list<File>
     * }
     *
     * @throws TrashedItemNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws RestoreConflictException
     * @throws ArchiveStorageException
     */
    public function execute(RestoreFilesDTO $dto, ?User $actor = null): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $dto->fileIds)));

        /** @var list<File> $trashedFiles */
        $trashedFiles = [];
        $cloudConfigured = $this->cloudStorage->isCloudConfigured();

        /** @var array<int, array<string, int>> $plannedFileNames */
        $plannedFileNames = [];
        /** @var array<string, array<string, int>> $plannedAncestorNames */
        $plannedAncestorNames = [];

        foreach ($uniqueIds as $fileId) {
            $file = $this->recycleBinRepository->findTrashedFileById($fileId);

            if ($file === null) {
                throw TrashedItemNotFoundException::file();
            }

            $this->accessGuard->assertCanManageFile($actor, $file);

            if ($cloudConfigured && $file->status === File::STATUS_UPLOADED && ! $this->cloudStorage->existsOnCloud((string) $file->storage_key)) {
                throw new ArchiveStorageException("الملف ({$file->original_name}) غير موجود على AWS S3 ولا يمكن استعادته.");
            }

            $folderId = (int) $file->folder_id;

            if ($dto->onConflict !== RestoreFilesDTO::CONFLICT_RENAME) {
                $lowerName = mb_strtolower(trim((string) $file->original_name));

                if (
                    $this->fileRepository->existsWithNameInFolder((string) $file->original_name, $folderId, (int) $file->id)
                    || isset($plannedFileNames[$folderId][$lowerName])
                ) {
                    throw RestoreConflictException::duplicateFileName((string) $file->original_name);
                }

                $plannedFileNames[$folderId][$lowerName] = (int) $file->id;

                $parentFolder = $this->recycleBinRepository->findFolderIncludingTrashed($folderId);

                if ($parentFolder !== null) {
                    foreach ($this->recycleBinRepository->resolveAncestorModels($parentFolder) as $ancestor) {
                        if (! $this->support->isTrashedFolder($ancestor)) {
                            continue;
                        }

                        $ancestorParentKey = (string) ($ancestor->parent_id ?? 'root');
                        $ancestorLowerName = mb_strtolower(trim((string) $ancestor->name));
                        $ancestorParentId = $ancestor->parent_id !== null ? (int) $ancestor->parent_id : null;

                        if (
                            $this->folderRepository->existsSiblingWithName((string) $ancestor->name, $ancestorParentId, (int) $ancestor->id)
                            || (isset($plannedAncestorNames[$ancestorParentKey][$ancestorLowerName]) && $plannedAncestorNames[$ancestorParentKey][$ancestorLowerName] !== (int) $ancestor->id)
                        ) {
                            throw RestoreConflictException::duplicateFolderName((string) $ancestor->name);
                        }

                        $plannedAncestorNames[$ancestorParentKey][$ancestorLowerName] = (int) $ancestor->id;
                    }
                }
            }

            $trashedFiles[] = $file;
        }

        /** @var list<File> $restoredFiles */
        $restoredFiles = [];

        foreach ($trashedFiles as $file) {
            $folderId = (int) $file->folder_id;

            $this->support->restoreTrashedAncestors($folderId, $dto->onConflict, $actor);

            // Reload file in case relocating a renamed ancestor updated its storage_key / thumbnail_key.
            $currentFile = $this->recycleBinRepository->findTrashedFileById((int) $file->id) ?? $file;
            $oldName = (string) $currentFile->original_name;

            $resolvedName = null;

            if ($this->fileRepository->existsWithNameInFolder($oldName, $folderId, (int) $currentFile->id)) {
                if ($dto->onConflict === RestoreFilesDTO::CONFLICT_RENAME) {
                    $resolvedName = $this->support->resolveUniqueFileName($oldName, $folderId, (int) $currentFile->id);
                } else {
                    throw RestoreConflictException::duplicateFileName($oldName);
                }
            }

            $restored = $this->recycleBinRepository->restoreFile($currentFile, $resolvedName);
            $this->support->attachFileMetadata($restored);
            $restoredFiles[] = $restored;

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'recycle_bin',
                event: ActivityEvent::RESTORED->value,
                description: "تمت استعادة الملف ({$restored->original_name}) من سلة المحذوفات.",
                subject: $restored,
                causer: $actor,
                properties: [
                    'file_id' => $restored->id,
                    'folder_id' => $restored->folder_id,
                    'old_name' => $oldName,
                    'new_name' => $restored->original_name,
                ],
            ));
        }

        $this->cacheInvalidator->clear();

        return [
            'restored_count' => count($restoredFiles),
            'files' => $restoredFiles,
        ];
    }
}
