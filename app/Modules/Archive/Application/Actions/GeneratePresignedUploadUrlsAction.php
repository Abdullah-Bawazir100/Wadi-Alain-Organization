<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\User;
use App\Modules\Archive\Application\DTOs\PresignArchiveUploadsDTO;
use App\Modules\Archive\Application\Services\ArchivePresignTicketStore;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Modules\Archive\Infrastructure\Services\ArchiveImageThumbnailGenerator;

class GeneratePresignedUploadUrlsAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
        private readonly ArchivePresignTicketStore $presignTicketStore = new ArchivePresignTicketStore,
    ) {}

    /**
     * Validate folder & department access, compute target S3 path,
     * and issue pre-signed PUT upload URLs locally without S3 round-trips or DB writes.
     *
     * @return array{
     *     folder_id: int,
     *     s3_folder_path: string,
     *     bucket: string,
     *     files: list<array{
     *         original_name: string,
     *         extension: string|null,
     *         mime_type: string|null,
     *         bucket: string,
     *         storage_key: string,
     *         upload_url: string,
     *         method: string,
     *         headers: array<string, string>,
     *         expires_in_seconds: int,
     *         expires_at: string
     *     }>
     * }
     *
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws ArchiveStorageException
     */
    public function execute(PresignArchiveUploadsDTO $dto, ?User $actor = null): array
    {
        $folder = $this->folderRepository->findById($dto->folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $this->accessGuard->assertCanAccessFolder($actor, $folder);

        $breadcrumbs = $this->folderRepository->resolveAncestorChain($folder);
        $ancestorNames = array_column($breadcrumbs, 'name');
        $s3FolderPath = $this->cloudStorage->buildFolderS3Path($ancestorNames);
        $bucket = $this->cloudStorage->bucketName();

        $presignedFiles = [];

        foreach ($dto->files as $item) {
            $extension = strtolower((string) pathinfo($item->originalName, PATHINFO_EXTENSION));
            $cleanExtension = $extension !== '' ? $extension : null;
            $cleanMime = $item->mimeType !== null && trim($item->mimeType) !== '' ? trim($item->mimeType) : null;

            $storageKey = $this->cloudStorage->generateFileStorageKey(
                ancestorNames: $ancestorNames,
                extension: $cleanExtension,
            );

            $signed = $this->cloudStorage->temporaryUploadUrl($storageKey, $cleanMime);

            $thumbnail = null;
            $thumbnailKey = null;

            if (ArchiveImageThumbnailGenerator::isThumbnailableImage($cleanExtension, $cleanMime)) {
                $thumbnailKey = $this->cloudStorage->generateThumbnailStorageKey($storageKey);
                $signedThumb = $this->cloudStorage->temporaryUploadUrl($thumbnailKey, 'image/webp');
                $thumbnail = [
                    'storage_key' => $thumbnailKey,
                    'upload_url' => $signedThumb['url'],
                    'method' => 'PUT',
                    'headers' => $signedThumb['headers'],
                    'expires_in_seconds' => $signedThumb['expires_in_seconds'],
                    'expires_at' => $signedThumb['expires_at'],
                ];
            }

            $ticketTtlMinutes = max(15, (int) ceil($signed['expires_in_seconds'] / 60) + 10);
            $this->presignTicketStore->issue(
                storageKey: $storageKey,
                folderId: (int) $folder->id,
                thumbnailKey: $thumbnailKey,
                mimeType: $cleanMime,
                ttlMinutes: $ticketTtlMinutes,
            );

            $presignedFiles[] = [
                'original_name' => $item->originalName,
                'extension' => $cleanExtension,
                'mime_type' => $cleanMime,
                'bucket' => $bucket,
                'storage_key' => $storageKey,
                'upload_url' => $signed['url'],
                'method' => 'PUT',
                'headers' => $signed['headers'],
                'expires_in_seconds' => $signed['expires_in_seconds'],
                'expires_at' => $signed['expires_at'],
                'thumbnail' => $thumbnail,
            ];
        }

        return [
            'folder_id' => (int) $folder->id,
            's3_folder_path' => $s3FolderPath,
            'bucket' => $bucket,
            'files' => $presignedFiles,
        ];
    }
}
