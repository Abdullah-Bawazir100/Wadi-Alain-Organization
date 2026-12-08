<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\Folder;
use App\Modules\Archive\Application\DTOs\FolderFilterDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListFoldersAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
    ) {}

    /**
     * @return array{paginator: LengthAwarePaginator, rootFolder: Folder}
     *
     * @throws FolderNotFoundException
     */
    public function execute(FolderFilterDTO $filter): array
    {
        $rootName = $this->cloudStorage->rootFolder();
        $rootFolder = $this->folderRepository->findRootFolder($rootName)
            ?? $this->folderRepository->findOrCreateRootFolder($rootName);

        if ($filter->parentId !== null && $this->folderRepository->findById($filter->parentId) === null) {
            throw new FolderNotFoundException('المجلد الأب المحدد غير موجود.');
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

        return [
            'paginator' => $this->folderRepository->paginate($effectiveFilter),
            'rootFolder' => $rootFolder,
        ];
    }
}
