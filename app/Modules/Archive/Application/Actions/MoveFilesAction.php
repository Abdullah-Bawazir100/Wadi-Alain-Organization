<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\MoveFilesDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\DuplicateFileNameException;
use App\Modules\Archive\Domain\Exceptions\FileNotFoundException;
use App\Modules\Archive\Domain\Exceptions\FileOperationConflictException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\InvalidFileMoveTargetException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

class MoveFilesAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * Move one or more archive files synchronously on AWS S3 (including thumbnails) and update DB atomically per file.
     *
     * @return Collection<int, File>
     *
     * @throws FileNotFoundException
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws InvalidFileMoveTargetException
     * @throws FileOperationConflictException
     * @throws DuplicateFileNameException
     * @throws ArchiveStorageException
     */
    public function execute(MoveFilesDTO $dto, ?User $actor = null): Collection
    {
        $uniqueFileIds = array_values(array_unique(array_map('intval', $dto->fileIds)));

        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        $targetFolder = $this->resolveTargetFolder($dto->targetFolderId, $rootFolder);
        $files = $this->loadAndValidateFiles($uniqueFileIds, $targetFolder, $actor);

        $targetChain = $this->folderRepository->resolveAncestorChain($targetFolder);
        $targetAncestorNames = array_column($targetChain, 'name');
        $isCloudConfigured = $this->cloudStorage->isCloudConfigured();

        $targetFolderS3Path = $isCloudConfigured
            ? $this->cloudStorage->ensureFolderOnCloud($targetAncestorNames)
            : $this->cloudStorage->buildFolderS3Path($targetAncestorNames);

        $movedFiles = collect();

        try {
            foreach ($files as $file) {
                $movedFiles->push($this->moveSingleFile(
                    file: $file,
                    targetFolder: $targetFolder,
                    targetFolderS3Path: $targetFolderS3Path,
                    isCloudConfigured: $isCloudConfigured,
                    actor: $actor,
                ));
            }
        } finally {
            if ($movedFiles->isNotEmpty()) {
                $this->cacheInvalidator->clear();
            }
        }

        return $movedFiles;
    }

    private function resolveTargetFolder(?int $targetFolderId, Folder $rootFolder): Folder
    {
        if ($targetFolderId === null) {
            return $rootFolder;
        }

        $targetFolder = $this->folderRepository->findById($targetFolderId);

        if ($targetFolder === null) {
            throw new FolderNotFoundException('المجلد الهدف المحدد غير موجود.');
        }

        return $targetFolder;
    }

    /**
     * @param  list<int>  $fileIds
     * @return list<File>
     */
    private function loadAndValidateFiles(array $fileIds, Folder $targetFolder, ?User $actor): array
    {
        $files = [];
        $seenNames = [];

        foreach ($fileIds as $fileId) {
            $file = $this->fileRepository->findById($fileId);

            if ($file === null) {
                throw new FileNotFoundException;
            }

            $this->accessGuard->assertCanMoveFile($actor, $file, $targetFolder);

            if ((int) $file->folder_id === (int) $targetFolder->id) {
                throw InvalidFileMoveTargetException::alreadyInSameFolder((string) $file->original_name);
            }

            if (in_array($file->status, [File::STATUS_PENDING, File::STATUS_UPLOADING], true)) {
                throw FileOperationConflictException::inFlightUpload((string) $file->original_name);
            }

            $normalizedName = mb_strtolower(trim((string) $file->original_name));

            if (
                isset($seenNames[$normalizedName])
                || $this->fileRepository->existsWithNameInFolder((string) $file->original_name, (int) $targetFolder->id, (int) $file->id)
            ) {
                throw new DuplicateFileNameException((string) $file->original_name);
            }

            $seenNames[$normalizedName] = true;
            $files[] = $file;
        }

        return $files;
    }

    private function moveSingleFile(
        File $file,
        Folder $targetFolder,
        string $targetFolderS3Path,
        bool $isCloudConfigured,
        ?User $actor,
    ): File {
        $oldFolderId = (int) $file->folder_id;
        $oldDepartmentId = $file->folder?->department_id !== null ? (int) $file->folder->department_id : null;
        $oldStorageKey = (string) $file->storage_key;
        $oldThumbnailKey = $file->thumbnail_key !== null && trim((string) $file->thumbnail_key) !== ''
            ? (string) $file->thumbnail_key
            : null;

        $objectBasename = basename($oldStorageKey);

        if ($objectBasename === '' || $objectBasename === '.' || $objectBasename === '..') {
            $objectBasename = $file->extension !== null && $file->extension !== ''
                ? Str::uuid()->toString().'.'.$file->extension
                : Str::uuid()->toString();
        }

        $newStorageKey = rtrim($targetFolderS3Path, '/').'/'.$objectBasename;
        $newThumbnailKey = $oldThumbnailKey !== null
            ? $this->cloudStorage->generateThumbnailStorageKey($newStorageKey)
            : null;

        if ($isCloudConfigured) {
            $this->cloudStorage->moveObjectOnCloud($oldStorageKey, $newStorageKey);

            if ($oldThumbnailKey !== null && $newThumbnailKey !== null) {
                try {
                    $this->cloudStorage->moveObjectOnCloud($oldThumbnailKey, $newThumbnailKey);
                } catch (Throwable $exception) {
                    // Best-effort rollback of main object if companion thumbnail relocation fails
                    try {
                        $this->cloudStorage->moveObjectOnCloud($newStorageKey, $oldStorageKey);
                    } catch (Throwable) {
                    }

                    throw $exception;
                }
            }
        }

        $movedFile = $this->fileRepository->moveFile(
            file: $file,
            newFolderId: (int) $targetFolder->id,
            newStorageKey: $newStorageKey,
            newThumbnailKey: $newThumbnailKey,
        );

        $newDepartmentId = $targetFolder->department_id !== null ? (int) $targetFolder->department_id : null;

        $this->activityLogger->record(new RecordActivityDTO(
            logName: 'archive',
            event: ActivityEvent::UPDATED->value,
            description: "تم نقل ملف الأرشيف ({$movedFile->original_name}) إلى ({$targetFolder->name}).",
            subject: $movedFile,
            causer: $actor,
            properties: [
                'file_id' => $movedFile->id,
                'old_folder_id' => $oldFolderId,
                'new_folder_id' => (int) $targetFolder->id,
                'old_department_id' => $oldDepartmentId,
                'new_department_id' => $newDepartmentId,
                'old_storage_key' => $oldStorageKey,
                'new_storage_key' => $newStorageKey,
                'old_thumbnail_key' => $oldThumbnailKey,
                'new_thumbnail_key' => $newThumbnailKey,
            ],
        ));

        return $movedFile;
    }
}
