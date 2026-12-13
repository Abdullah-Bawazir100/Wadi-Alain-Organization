<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\RecycleBin\Application\DTOs\RestoreFoldersDTO;
use App\Modules\RecycleBin\Application\Services\RecycleBinSupportService;
use App\Modules\RecycleBin\Domain\Exceptions\RestoreConflictException;
use App\Modules\RecycleBin\Domain\Exceptions\TrashedItemNotFoundException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\ActivityLog\Enums\ActivityEvent;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;

class RestoreFoldersAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly RecycleBinSupportService $support,
        private readonly ActivityLoggerInterface $activityLogger,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
    ) {}

    /**
     * Restore one or more trashed folders (optionally with all cascade-trashed contents)
     * back into their original archive path, auto-restoring trashed ancestors if needed.
     *
     * @return array{
     *     restored_count: int,
     *     include_contents: bool,
     *     folders: list<Folder>
     * }
     *
     * @throws TrashedItemNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws RestoreConflictException
     * @throws ArchiveStorageException
     */
    public function execute(RestoreFoldersDTO $dto, ?User $actor = null): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $dto->folderIds)));

        /** @var array<int, Folder> $foldersById */
        $foldersById = [];
        /** @var array<int, int> $depthsById */
        $depthsById = [];
        /** @var array<string, array<string, true>> $plannedActiveNames */
        $plannedActiveNames = [];

        foreach ($uniqueIds as $folderId) {
            $folder = $this->recycleBinRepository->findTrashedFolderById($folderId);

            if ($folder === null) {
                throw TrashedItemNotFoundException::folder();
            }

            $this->accessGuard->assertCanManageFolder($actor, $folder);

            $ancestors = $this->recycleBinRepository->resolveAncestorModels($folder);
            $foldersById[$folderId] = $folder;
            $depthsById[$folderId] = count($ancestors);

            if ($dto->onConflict !== RestoreFoldersDTO::CONFLICT_RENAME) {
                foreach ($ancestors as $ancestor) {
                    if (! $this->support->isTrashedFolder($ancestor)) {
                        continue;
                    }

                    $ancestorParentKey = (string) ($ancestor->parent_id ?? 'root');
                    $ancestorLowerName = mb_strtolower(trim((string) $ancestor->name));
                    $ancestorParentId = $ancestor->parent_id !== null ? (int) $ancestor->parent_id : null;

                    if (
                        $this->folderRepository->existsSiblingWithName((string) $ancestor->name, $ancestorParentId, (int) $ancestor->id)
                        || isset($plannedActiveNames[$ancestorParentKey][$ancestorLowerName])
                    ) {
                        // A second target in the same batch targeting the same trashed ancestor is expected and safe.
                        $existingBySameId = $plannedActiveNames[$ancestorParentKey][$ancestorLowerName] ?? null;

                        if ($existingBySameId !== (int) $ancestor->id) {
                            throw RestoreConflictException::duplicateFolderName((string) $ancestor->name);
                        }
                    }

                    $plannedActiveNames[$ancestorParentKey][$ancestorLowerName] = (int) $ancestor->id;
                }
            }
        }

        // Restore shallower folders before nested ones so cascade children are handled consistently.
        usort($uniqueIds, static fn (int $a, int $b): int => ($depthsById[$a] ?? 0) <=> ($depthsById[$b] ?? 0));

        /** @var list<Folder> $restoredFolders */
        $restoredFolders = [];
        $cloudConfigured = $this->cloudStorage->isCloudConfigured();

        foreach ($uniqueIds as $folderId) {
            $freshTrashed = $this->recycleBinRepository->findTrashedFolderById($folderId);

            if ($freshTrashed === null) {
                // Already restored as part of a shallow ancestor in the same batch with include_contents=true.
                $alreadyRestored = $this->folderRepository->findById($folderId);

                if ($alreadyRestored !== null) {
                    $this->support->attachFolderMetadata($alreadyRestored);
                    $restoredFolders[] = $alreadyRestored;
                }

                continue;
            }

            $parentId = $freshTrashed->parent_id !== null ? (int) $freshTrashed->parent_id : null;

            $this->support->restoreTrashedAncestors($parentId, $dto->onConflict, $actor);

            // Re-read ancestor names after ancestor restoration (in case an ancestor was auto-renamed).
            $oldChainNames = array_map(
                static fn (Folder $node): string => (string) $node->name,
                $this->recycleBinRepository->resolveAncestorModels($freshTrashed)
            );
            $oldS3Path = $this->cloudStorage->buildFolderS3Path($oldChainNames);
            $oldName = (string) $freshTrashed->name;

            $resolvedName = null;

            if ($this->folderRepository->existsSiblingWithName($oldName, $parentId, (int) $freshTrashed->id)) {
                if ($dto->onConflict === RestoreFoldersDTO::CONFLICT_RENAME) {
                    $resolvedName = $this->support->resolveUniqueFolderName($oldName, $parentId, (int) $freshTrashed->id);
                } else {
                    throw RestoreConflictException::duplicateFolderName($oldName);
                }
            }

            $cascadeIds = $dto->includeContents
                ? $this->recycleBinRepository->collectCascadeTrashedFolderIds((int) $freshTrashed->id)
                : [(int) $freshTrashed->id];

            $restored = $this->recycleBinRepository->restoreFolder(
                folder: $freshTrashed,
                newName: $resolvedName,
                includeContents: $dto->includeContents,
                cascadeFolderIds: $cascadeIds,
            );

            if ($cloudConfigured) {
                foreach ($cascadeIds as $cascadeId) {
                    $node = $this->folderRepository->findById($cascadeId);

                    if ($node !== null) {
                        $nodeChain = $this->folderRepository->resolveAncestorChain($node);
                        $this->cloudStorage->ensureFolderOnCloud(array_column($nodeChain, 'name'));
                    }
                }

                $newChain = $this->folderRepository->resolveAncestorChain($restored);
                $newS3Path = $this->cloudStorage->buildFolderS3Path(array_column($newChain, 'name'));

                if ($resolvedName !== null && $oldS3Path !== $newS3Path) {
                    $subtreeWithTrashed = $this->folderRepository->collectSubtreeFolderIdsWithTrashed((int) $restored->id);
                    $this->support->relocateFolderSubtreeObjectsOnS3($oldS3Path, $newS3Path, $subtreeWithTrashed, $parentId);
                }
            }

            $this->support->attachFolderMetadata($restored);
            $restoredFolders[] = $restored;

            $this->activityLogger->record(new RecordActivityDTO(
                logName: 'recycle_bin',
                event: ActivityEvent::RESTORED->value,
                description: "تمت استعادة المجلد ({$restored->name}) من سلة المحذوفات.",
                subject: $restored,
                causer: $actor,
                properties: [
                    'folder_id' => $restored->id,
                    'old_name' => $oldName,
                    'new_name' => $restored->name,
                    'include_contents' => $dto->includeContents,
                    'restored_cascade_folders_count' => count($cascadeIds),
                ],
            ));
        }

        $this->cacheInvalidator->clear();

        return [
            'restored_count' => count($restoredFolders),
            'include_contents' => $dto->includeContents,
            'folders' => $restoredFolders,
        ];
    }
}
