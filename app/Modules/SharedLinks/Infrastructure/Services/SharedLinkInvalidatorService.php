<?php

namespace App\Modules\SharedLinks\Infrastructure\Services;

use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Shared\Archive\Contracts\SharedLinkInvalidatorInterface;

class SharedLinkInvalidatorService implements SharedLinkInvalidatorInterface
{
    public function __construct(
        private readonly SharedLinkRepositoryInterface $sharedLinkRepository,
    ) {}

    public function revokeForFolders(array $folderIds, ?int $revokedBy = null): void
    {
        $this->sharedLinkRepository->revokeForFolders($folderIds, $revokedBy);
    }

    public function revokeForFiles(array $fileIds, ?int $revokedBy = null): void
    {
        $this->sharedLinkRepository->revokeForFiles($fileIds, $revokedBy);
    }

    public function purgeForFolders(array $folderIds): void
    {
        $this->sharedLinkRepository->purgeForFolders($folderIds);
    }

    public function purgeForFiles(array $fileIds): void
    {
        $this->sharedLinkRepository->purgeForFiles($fileIds);
    }
}
