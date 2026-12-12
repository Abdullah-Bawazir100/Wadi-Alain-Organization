<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\ProtectedArchiveFolderException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\RecycleBin\Application\DTOs\ForceDeleteItemsDTO;
use App\Modules\RecycleBin\Application\Services\RecycleBinSupportService;
use App\Modules\RecycleBin\Domain\Exceptions\TrashedItemNotFoundException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Archive\Contracts\SharedLinkInvalidatorInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class ForceDeleteFoldersAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly RecycleBinSupportService $support,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
        private readonly ?SharedLinkInvalidatorInterface $sharedLinkInvalidator = null,
    ) {}

    /**
     * Permanently delete one or more trashed folders (and all nested trashed/descendant folders & files)
     * from AWS S3 FIRST, then remove database rows bottom-up.
     *
     * @return array{
     *     deleted_folders_count: int,
     *     deleted_subfolders_count: int,
     *     deleted_files_count: int,
     *     folder_ids: list<int>
     * }
     *
     * @throws TrashedItemNotFoundException
     * @throws ProtectedArchiveFolderException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws ArchiveStorageException
     */
    public function execute(ForceDeleteItemsDTO $dto, ?User $actor = null): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $dto->ids)));

        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName);

        /** @var array<int, Folder> $foldersById */
        $foldersById = [];
        /** @var array<int, list<int>> $bottomUpById */
        $bottomUpById = [];
        /** @var array<int, true> $descendantsOfOtherSelected */
        $descendantsOfOtherSelected = [];

        foreach ($uniqueIds as $folderId) {
            $folder = $this->recycleBinRepository->findTrashedFolderById($folderId);

            if ($folder === null) {
                throw TrashedItemNotFoundException::folder();
            }

            if ($folder->parent_id === null || ($rootFolder !== null && (int) $folder->id === (int) $rootFolder->id)) {
                throw ProtectedArchiveFolderException::cannotDeleteRootFolder();
            }

            if ($rootFolder !== null && (int) $folder->parent_id === (int) $rootFolder->id && $folder->department_id !== null) {
                throw ProtectedArchiveFolderException::cannotDeleteDepartmentFolder((string) $folder->name);
            }

            $this->accessGuard->assertCanManageFolder($actor, $folder);

            $bottomUp = $this->recycleBinRepository->collectAllDescendantFolderIdsBottomUp($folderId);
            $foldersById[$folderId] = $folder;
            $bottomUpById[$folderId] = $bottomUp;

            foreach ($bottomUp as $descendantId) {
                if ($descendantId !== $folderId) {
                    $descendantsOfOtherSelected[$descendantId] = true;
                }
            }
        }

        $topTargetIds = array_values(array_filter(
            $uniqueIds,
            static fn (int $id): bool => ! isset($descendantsOfOtherSelected[$id])
        ));

        /** @var list<int> $allBottomUpFolderIds */
        $allBottomUpFolderIds = [];
        /** @var list<array{folder: Folder, s3_path: string}> $directoriesToCheck */
        $directoriesToCheck = [];

        foreach ($topTargetIds as $topId) {
            array_push($allBottomUpFolderIds, ...$bottomUpById[$topId]);

            $targetFolder = $foldersById[$topId];
            $chain = $this->recycleBinRepository->resolveAncestorModels($targetFolder);
            $s3Path = $this->cloudStorage->buildFolderS3Path(
                array_map(static fn (Folder $node): string => (string) $node->name, $chain)
            );

            $directoriesToCheck[] = [
                'folder' => $targetFolder,
                's3_path' => $s3Path,
            ];
        }

        $allBottomUpFolderIds = array_values(array_unique($allBottomUpFolderIds));

        $files = $this->recycleBinRepository->getAllFilesInFoldersWithTrashed($allBottomUpFolderIds);
        $fileIds = $files->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();

        $s3Keys = [];

        foreach ($files as $file) {
            if (is_string($file->storage_key) && trim($file->storage_key) !== '') {
                $s3Keys[] = $file->storage_key;
            }

            if (is_string($file->thumbnail_key) && trim($file->thumbnail_key) !== '') {
                $s3Keys[] = $file->thumbnail_key;
            }
        }

        // Step 1: Purge AWS S3 objects & unshared directory prefixes FIRST so S3 storage is genuinely freed
        // before database records disappear (if S3 fails, nothing is wiped from DB and user can retry).
        if ($this->cloudStorage->isCloudConfigured()) {
            $this->cloudStorage->deleteObjectsOnCloud($s3Keys);

            foreach ($directoriesToCheck as $dirInfo) {
                $parentId = $dirInfo['folder']->parent_id !== null ? (int) $dirInfo['folder']->parent_id : null;

                if (! $this->support->activeSiblingSharesS3Path($parentId, $dirInfo['s3_path'])) {
                    $this->cloudStorage->deleteDirectoryOnCloud($dirInfo['s3_path']);
                }
            }
        }

        // Step 2: Permanently delete files and folders bottom-up from the database.
        $this->recycleBinRepository->forceDeleteFoldersAndFiles($fileIds, $allBottomUpFolderIds);

        $this->sharedLinkInvalidator?->purgeForFolders($allBottomUpFolderIds);
        $this->sharedLinkInvalidator?->purgeForFiles($fileIds);

        $this->cacheInvalidator->clear();

        $deletedSubfoldersCount = max(0, count($allBottomUpFolderIds) - count($topTargetIds));

        foreach ($topTargetIds as $topId) {
            $folder = $foldersById[$topId];

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'recycle_bin',
                event: ActivityEvent::FORCE_DELETED->value,
                description: "تم الحذف النهائي للمجلد ({$folder->name}) ومحتوياته وتفريغ مساحته من AWS S3.",
                subject: $folder,
                causer: $actor,
                properties: [
                    'folder_id' => $folder->id,
                    'deleted_subfolders_count' => max(0, count($bottomUpById[$topId]) - 1),
                    'deleted_files_count' => $files->whereIn('folder_id', $bottomUpById[$topId])->count(),
                ],
            ));
        }

        return [
            'deleted_folders_count' => count($topTargetIds),
            'deleted_subfolders_count' => $deletedSubfoldersCount,
            'deleted_files_count' => count($fileIds),
            'folder_ids' => $topTargetIds,
        ];
    }
}
