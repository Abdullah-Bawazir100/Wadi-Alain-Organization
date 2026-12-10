<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\RecycleBin\Application\Services\RecycleBinSupportService;
use App\Modules\RecycleBin\Domain\Exceptions\TrashedItemNotFoundException;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;

class GetTrashedFolderDetailsAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly RecycleBinSupportService $support,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
    ) {}

    /**
     * @throws TrashedItemNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function execute(int $folderId, ?User $actor = null): Folder
    {
        $folder = $this->recycleBinRepository->findTrashedFolderWithContents($folderId);

        if ($folder === null) {
            throw TrashedItemNotFoundException::folder();
        }

        $this->accessGuard->assertCanManageFolder($actor, $folder);

        $this->support->attachFolderMetadata($folder, recursive: true);

        return $folder;
    }
}
