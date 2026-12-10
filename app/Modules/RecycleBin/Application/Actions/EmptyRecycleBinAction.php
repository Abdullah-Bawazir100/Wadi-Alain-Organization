<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\User;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\RecycleBin\Application\DTOs\ForceDeleteItemsDTO;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;

class EmptyRecycleBinAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly ForceDeleteFilesAction $forceDeleteFilesAction,
        private readonly ForceDeleteFoldersAction $forceDeleteFoldersAction,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
    ) {}

    /**
     * Permanently purge all trashed items accessible to the actor (scoped by active department for non-Super-Admins).
     *
     * @return array{
     *     deleted_folders_count: int,
     *     deleted_subfolders_count: int,
     *     deleted_files_count: int,
     *     folder_ids: list<int>,
     *     file_ids: list<int>
     * }
     *
     * @throws ArchiveStorageException
     */
    public function execute(?User $actor = null): array
    {
        $accessibleDepartments = $this->accessGuard->accessibleDepartmentIds($actor);
        $roots = $this->recycleBinRepository->collectAllAccessibleTrashedRootIds($accessibleDepartments);

        $deletedStandaloneFiles = 0;

        if ($roots['file_ids'] !== []) {
            $fileResult = $this->forceDeleteFilesAction->execute(
                new ForceDeleteItemsDTO($roots['file_ids']),
                $actor,
            );
            $deletedStandaloneFiles = $fileResult['deleted_count'];
        }

        $folderResult = [
            'deleted_folders_count' => 0,
            'deleted_subfolders_count' => 0,
            'deleted_files_count' => 0,
            'folder_ids' => [],
        ];

        if ($roots['folder_ids'] !== []) {
            $folderResult = $this->forceDeleteFoldersAction->execute(
                new ForceDeleteItemsDTO($roots['folder_ids']),
                $actor,
            );
        }

        return [
            'deleted_folders_count' => $folderResult['deleted_folders_count'],
            'deleted_subfolders_count' => $folderResult['deleted_subfolders_count'],
            'deleted_files_count' => $deletedStandaloneFiles + $folderResult['deleted_files_count'],
            'folder_ids' => $folderResult['folder_ids'],
            'file_ids' => $roots['file_ids'],
        ];
    }
}
