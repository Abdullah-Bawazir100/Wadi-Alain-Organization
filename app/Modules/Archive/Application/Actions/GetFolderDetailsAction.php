<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\User;
use App\Modules\Archive\Application\DTOs\FolderDetailsResultDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;

class GetFolderDetailsAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     */
    public function execute(int $folderId, ?User $actor = null): FolderDetailsResultDTO
    {
        $folder = $this->folderRepository->findByIdWithContents($folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $this->accessGuard->assertCanAccessFolder($actor, $folder);

        $breadcrumbs = $this->folderRepository->resolveAncestorChain($folder);
        $names = array_column($breadcrumbs, 'name');
        $s3Path = $this->cloudStorage->buildFolderS3Path($names);
        $folder->setAttribute('path', implode('/', $names));
        $folder->setAttribute('s3_path', $s3Path);
        $folder->setAttribute('breadcrumbs', $breadcrumbs);

        return new FolderDetailsResultDTO(
            folder: $folder,
            s3Path: $s3Path,
            breadcrumbs: $breadcrumbs,
        );
    }
}
