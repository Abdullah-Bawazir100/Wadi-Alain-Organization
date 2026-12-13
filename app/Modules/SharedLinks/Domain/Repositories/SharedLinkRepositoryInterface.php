<?php

namespace App\Modules\SharedLinks\Domain\Repositories;

use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\DTOs\SharedLinkFilterDTO;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface SharedLinkRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): SharedLink;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(SharedLink $link, array $attributes): SharedLink;

    public function findByUuid(string $uuid): ?SharedLink;

    public function findByTokenHash(string $tokenHash): ?SharedLink;

    public function paginateForActor(SharedLinkFilterDTO $filter): LengthAwarePaginator;

    public function revoke(SharedLink $link, ?int $revokedBy = null): SharedLink;

    public function recordAccess(SharedLink $link): void;

    public function recordDownload(SharedLink $link): void;

    /**
     * @param  list<int>  $folderIds
     */
    public function revokeForFolders(array $folderIds, ?int $revokedBy = null): void;

    /**
     * @param  list<int>  $fileIds
     */
    public function revokeForFiles(array $fileIds, ?int $revokedBy = null): void;

    /**
     * @param  list<int>  $folderIds
     */
    public function purgeForFolders(array $folderIds): void;

    /**
     * @param  list<int>  $fileIds
     */
    public function purgeForFiles(array $fileIds): void;

    public function findActiveFolder(int $id): ?Folder;

    public function findActiveFile(int $id): ?File;

    /**
     * @return Collection<int, Folder>
     */
    public function getActiveChildFolders(int $folderId, ?string $search = null): Collection;

    public function paginateActiveFilesInFolder(int $folderId, PublicShareFolderFilterDTO $filter): LengthAwarePaginator;

    /**
     * Resolve active folder chain strictly bounded by `$sharedRootFolderId`.
     * Returns null if `$targetFolder` is deleted or moved outside `$sharedRootFolderId`.
     *
     * @return list<array{id: int, name: string}>|null
     */
    public function resolveScopedAncestorChain(Folder $targetFolder, int $sharedRootFolderId): ?array;
}
