<?php

namespace App\Modules\Archive\Application\Actions;

use App\Modules\Archive\Application\DTOs\FileFilterDTO;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListFilesAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
        private readonly FolderRepositoryInterface $folderRepository,
    ) {}

    /**
     * @throws FolderNotFoundException
     */
    public function execute(FileFilterDTO $filter): LengthAwarePaginator
    {
        if ($filter->folderId !== null && $this->folderRepository->findById($filter->folderId) === null) {
            throw new FolderNotFoundException;
        }

        return $this->fileRepository->paginate($filter);
    }
}
