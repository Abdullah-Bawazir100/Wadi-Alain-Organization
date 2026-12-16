<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Application\Services\ArchivePathResolver;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListFoldersAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
        private readonly ArchivePathResolver $pathResolver = new ArchivePathResolver,
    ) {}

    /**
     * @return array{paginator: LengthAwarePaginator, rootFolder: Folder}
     *
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function execute(FolderFilterDTO $filter, ?User $actor = null): array
    {
        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName);

        if ($filter->parentId !== null) {
            $parent = $this->folderRepository->findById($filter->parentId);

            if ($parent === null) {
                throw new FolderNotFoundException('المجلد الأب المحدد غير موجود.');
            }

            // Entering a specific folder (other than the Root Folder) requires general or own active department access
            if ((int) $parent->id !== (int) $rootFolder->id) {
                $this->accessGuard->assertCanAccessFolder($actor, $parent);
            }
        }

        $effectiveFilter = (! $filter->hasParentFilter && ! $filter->allLevels && $filter->search === null)
            ? new FolderFilterDTO(
                parentId: (int) $rootFolder->id,
                hasParentFilter: true,
                departmentId: $filter->departmentId,
                search: null,
                allLevels: false,
                perPage: $filter->perPage,
            )
            : new FolderFilterDTO(
                parentId: $filter->parentId,
                hasParentFilter: $filter->hasParentFilter,
                departmentId: $filter->departmentId,
                search: $filter->search,
                allLevels: $filter->allLevels || $filter->search !== null,
                perPage: $filter->perPage,
                excludeFolderId: $filter->hasParentFilter ? null : (int) $rootFolder->id,
            );

        $paginator = $this->folderRepository->paginate($effectiveFilter);
        $this->pathResolver->attachFolderPaths($paginator->items(), $this->folderRepository, $this->cloudStorage);

        return [
            'paginator' => $paginator,
            'rootFolder' => $rootFolder,
        ];
    }
}
