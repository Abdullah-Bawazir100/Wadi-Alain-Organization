<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\SoftDeleteFoldersDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\FolderHasContentsException;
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
use App\Shared\Archive\Contracts\SharedLinkInvalidatorInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class SoftDeleteFoldersAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
        private readonly ?SharedLinkInvalidatorInterface $sharedLinkInvalidator = null,
    ) {}

    /**
     * Move one or more archive folders (including empty or populated nested subtrees)
     * into the Recycle Bin without deleting objects from AWS S3.
     *
     * @return array{
     *     deleted_folders_count: int,
     *     deleted_subfolders_count: int,
     *     deleted_files_count: int,
     *     folder_ids: list<int>
     * }
     *
     * @throws FolderNotFoundException
     * @throws ProtectedArchiveFolderException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws FolderHasPendingUploadsException
     * @throws FolderHasContentsException
     */
    public function execute(SoftDeleteFoldersDTO $dto, ?User $actor = null): array
    {
        $uniqueFolderIds = array_values(array_unique(array_map('intval', $dto->folderIds)));

        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName, $actor?->id);

        /** @var array<int, Folder> $foldersById */
        $foldersById = [];
        /** @var array<int, list<int>> $subtreesById */
        $subtreesById = [];
        /** @var array<int, true> $descendantIdsOfOtherSelected */
        $descendantIdsOfOtherSelected = [];

        foreach ($uniqueFolderIds as $folderId) {
            $folder = $this->folderRepository->findById($folderId);

            if ($folder === null) {
                throw new FolderNotFoundException;
            }

            $this->accessGuard->assertCanDeleteFolder($actor, $folder, $rootFolder);

            $subtreeIds = $this->folderRepository->collectSubtreeFolderIds((int) $folder->id);

            if ($this->fileRepository->hasInFlightUploadsInFolders($subtreeIds)) {
                throw new FolderHasPendingUploadsException(
                    'لا يمكن حذف المجلد حالياً لوجود ملفات قيد الرفع بداخله. يرجى الانتظار حتى يكتمل رفعها.'
                );
            }

            $foldersById[$folderId] = $folder;
            $subtreesById[$folderId] = $subtreeIds;

            foreach ($subtreeIds as $descendantId) {
                if ($descendantId !== $folderId) {
                    $descendantIdsOfOtherSelected[$descendantId] = true;
                }
            }
        }

        // Only soft-delete top-level selected roots explicitly; selected children will cascade under their parent.
        $topTargetIds = array_values(array_filter(
            $uniqueFolderIds,
            static fn (int $id): bool => ! isset($descendantIdsOfOtherSelected[$id])
        ));

        if (! $dto->confirm) {
            $allSubtreeIds = [];

            foreach ($topTargetIds as $folderId) {
                array_push($allSubtreeIds, ...$subtreesById[$folderId]);
            }

            $allSubtreeIds = array_values(array_unique($allSubtreeIds));
            $subfoldersCount = max(0, count($allSubtreeIds) - count($topTargetIds));
            $filesCount = $this->fileRepository->countFilesInFolders($allSubtreeIds);

            if ($subfoldersCount > 0 || $filesCount > 0) {
                $firstFolder = $foldersById[$topTargetIds[0]];

                throw new FolderHasContentsException(
                    foldersCount: count($topTargetIds),
                    subfoldersCount: $subfoldersCount,
                    filesCount: $filesCount,
                    folderName: count($topTargetIds) === 1 ? (string) $firstFolder->name : null,
                );
            }
        }

        $deletedSubfoldersCount = 0;
        $deletedFilesCount = 0;

        foreach ($topTargetIds as $folderId) {
            $folder = $foldersById[$folderId];
            $counts = $this->folderRepository->softDeleteSubtree(
                folder: $folder,
                activeSubtreeFolderIds: $subtreesById[$folderId],
                deletedBy: $actor?->id,
            );

            $deletedSubfoldersCount += $counts['deleted_subfolders_count'];
            $deletedFilesCount += $counts['deleted_files_count'];

            $this->sharedLinkInvalidator?->revokeForFolders($subtreesById[$folderId], $actor?->id);

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'archive',
                event: ActivityEvent::DELETED->value,
                description: "تم نقل مجلد الأرشيف ({$folder->name}) إلى سلة المحذوفات.",
                subject: $folder,
                causer: $actor,
                properties: [
                    'folder_id' => $folder->id,
                    'deleted_subfolders_count' => $counts['deleted_subfolders_count'],
                    'deleted_files_count' => $counts['deleted_files_count'],
                ],
            ));
        }

        $this->cacheInvalidator->clear();

        return [
            'deleted_folders_count' => count($topTargetIds),
            'deleted_subfolders_count' => $deletedSubfoldersCount,
            'deleted_files_count' => $deletedFilesCount,
            'folder_ids' => $topTargetIds,
        ];
    }
}
