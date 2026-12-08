<?php

namespace App\Modules\Archive\Application\Actions;

use App\Models\File;
use App\Models\User;
use App\Modules\Archive\Application\DTOs\UploadArchiveFilesDTO;
use App\Modules\Archive\Application\Jobs\UploadArchiveFileToS3Job;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\ArchiveStorageException;
use App\Modules\Archive\Domain\Exceptions\FolderNotFoundException;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Domain\Services\ArchiveFolderAccessGuard;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\Collection;

class UploadFilesAction
{
    public function __construct(
        private readonly FolderRepositoryInterface $folderRepository,
        private readonly FileRepositoryInterface $fileRepository,
        private readonly ArchiveCloudStorageInterface $cloudStorage,
        private readonly ResponseCacheInvalidatorInterface $cacheInvalidator,
        private readonly ArchiveFolderAccessGuard $accessGuard = new ArchiveFolderAccessGuard,
    ) {}

    /**
     * @return Collection<int, File>
     *
     * @throws FolderNotFoundException
     * @throws UnauthorizedDepartmentFolderAccessException
     * @throws ArchiveStorageException
     */
    public function execute(UploadArchiveFilesDTO $dto, ?User $actor = null): Collection
    {
        $folder = $this->folderRepository->findById($dto->folderId);

        if ($folder === null) {
            throw new FolderNotFoundException;
        }

        $this->accessGuard->assertCanAccessFolder($actor, $folder);

        $breadcrumbs = $this->folderRepository->resolveAncestorChain($folder);
        $ancestorNames = array_column($breadcrumbs, 'name');

        $this->cloudStorage->ensureFolderOnCloud($ancestorNames);

        $bucket = $this->cloudStorage->bucketName();
        $queueName = $this->resolveQueueName();
        $createdFiles = collect();

        foreach ($dto->files as $uploadedFile) {
            $stagedPath = $this->cloudStorage->stageUploadedFile($uploadedFile);
            $originalName = $uploadedFile->getClientOriginalName();
            $extension = strtolower($uploadedFile->getClientOriginalExtension() ?: ($uploadedFile->extension() ?? ''));
            $mimeType = $uploadedFile->getClientMimeType() ?: $uploadedFile->getMimeType();
            $size = (int) ($uploadedFile->getSize() ?: 0);

            $storageKey = $this->cloudStorage->generateFileStorageKey(
                ancestorNames: $ancestorNames,
                extension: $extension !== '' ? $extension : null,
            );

            $fileRecord = $this->fileRepository->create([
                'original_name' => $originalName,
                'storage_key' => $storageKey,
                'bucket' => $bucket,
                'mime_type' => $mimeType,
                'extension' => $extension !== '' ? $extension : null,
                'status' => File::STATUS_PENDING,
                'size' => $size,
                'folder_id' => $folder->id,
                'uploaded_by' => $actor?->id,
            ]);

            UploadArchiveFileToS3Job::dispatch($fileRecord->id, $stagedPath)->onQueue($queueName);

            $createdFiles->push($this->fileRepository->findById($fileRecord->id) ?? $fileRecord);
        }

        $this->cacheInvalidator->clear();

        return $createdFiles;
    }

    private function resolveQueueName(): string
    {
        if (function_exists('app') && app()->bound('config')) {
            return (string) config('filesystems.archive_upload_queue', 'default');
        }

        return 'default';
    }
}
