<?php

namespace App\Modules\Archive\Application\Jobs;

use App\Modules\Archive\Application\Services\ArchiveFolderSubtreeRelocator;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RelocateArchiveFolderOnS3Job implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    /**
     * @param  list<int>  $subtreeFolderIds
     */
    public function __construct(
        public readonly string $oldS3Path,
        public readonly string $newS3Path,
        public readonly array $subtreeFolderIds,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(
        FolderRepositoryInterface $folderRepository,
        FileRepositoryInterface $fileRepository,
        ArchiveCloudStorageInterface $cloudStorage,
        ResponseCacheInvalidatorInterface $cacheInvalidator,
        ArchiveFolderSubtreeRelocator $subtreeRelocator = new ArchiveFolderSubtreeRelocator,
    ): void {
        $subtreeRelocator->relocate(
            folderRepository: $folderRepository,
            fileRepository: $fileRepository,
            cloudStorage: $cloudStorage,
            oldS3Path: $this->oldS3Path,
            newS3Path: $this->newS3Path,
            subtreeFolderIds: $this->subtreeFolderIds,
        );

        $cacheInvalidator->clear();
    }
}
