<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Domain\Exceptions\FileNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;

class GetFileDetailsAction
{
    public function __construct(
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @throws FileNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function execute(int $fileId, ?User $actor = null): File
    {
        $file = $this->fileRepository->findById($fileId);

        if ($file === null) {
            throw new FileNotFoundException;
        }

        $this->accessGuard->assertCanAccessFile($actor, $file);

        return $file;
    }
}
