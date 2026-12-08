<?php

namespace App\Modules\Archive\Application\Actions;

use App\Modules\Archive\Application\DTOs\FolderDetailsResultDTO;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;

class GetFolderDetailsAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
    ) {}

    /**
     * @throws FolderNotFoundException
     */
    public function execute(int $folderId): FolderDetailsResultDTO
    {
        $folder = $this->folderRepository->findByIdWithContents($folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $breadcrumbs = $this->folderRepository->resolveAncestorChain($folder);
        $s3Path = $this->cloudStorage->buildFolderS3Path(array_column($breadcrumbs, 'name'));
        $folder->setAttribute('s3_path', $s3Path);
        $folder->setAttribute('breadcrumbs', $breadcrumbs);

        return new FolderDetailsResultDTO(
            folder: $folder,
            s3Path: $s3Path,
            breadcrumbs: $breadcrumbs,
        );
    }
}
