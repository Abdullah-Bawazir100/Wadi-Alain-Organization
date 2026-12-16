<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\User;
use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Application\Services\ArchivePathResolver;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListFilesAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
        private readonly ArchivePathResolver $pathResolver = new ArchivePathResolver,
    ) {}

    /**
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function execute(FileFilterDTO $filter, ?User $actor = null): LengthAwarePaginator
    {
        $accessibleDepartmentIds = $this->accessGuard->accessibleDepartmentIds($actor);

        if ($filter->folderId !== null) {
            $folder = $this->folderRepository->findById($filter->folderId);

            if ($folder === null) {
                throw new FolderNotFoundException;
            }

            if (! $this->accessGuard->canAccessFolderWith($folder, $accessibleDepartmentIds)) {
                throw UnauthorizedDepartmentFolderAccessException::cannotAccessFolder();
            }
        }

        $paginator = $this->fileRepository->paginate($filter->withAccessibleDepartmentIds($accessibleDepartmentIds));
        $this->pathResolver->attachFilePaths($paginator->items(), $this->folderRepository);

        return $paginator;
    }
}
