<?php

namespace Database\Seeders;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Throwable;

class ArchiveRootFolderSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $cloudStorage = app(ArchiveCloudStorageInterface::class);
        $folderRepository = app(FolderRepositoryInterface::class);

        $configuredRootName = $cloudStorage->configuredRootFolder();
        $adminId = User::query()->where('user_name', 'admin')->value('id');

        $existingRenamedRoot = Folder::query()
            ->whereNull('parent_id')
            ->whereNull('department_id')
            ->whereHas('children')
            ->orderBy('id')
            ->first();

        $rootFolder = $existingRenamedRoot ?? $folderRepository->findOrCreateRootFolder(
            rootName: $configuredRootName,
            createdBy: $adminId !== null ? (int) $adminId : null,
        );

        if ($this->shouldCreateOnCloud()) {
            $cloudStorage->ensureFolderOnCloud([$rootFolder->name]);
        }

        if (app()->bound(ResponseCacheInvalidatorInterface::class)) {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        }

        $this->command?->info("Archive root folder seeded: {$rootFolder->name} (ID: {$rootFolder->id})");
    }

    private function shouldCreateOnCloud(): bool
    {
        $diskName = (string) config('filesystems.archive_disk', 's3');
        $diskConfig = (array) config("filesystems.disks.{$diskName}", []);
        $driver = (string) ($diskConfig['driver'] ?? '');

        if ($driver !== 's3') {
            return true;
        }

        $hasKey = is_string($diskConfig['key'] ?? null) && trim($diskConfig['key']) !== '';
        $hasBucket = is_string($diskConfig['bucket'] ?? null) && trim($diskConfig['bucket']) !== '';
        $hasRegion = is_string($diskConfig['region'] ?? null) && trim($diskConfig['region']) !== '';

        if ($hasKey && $hasBucket && $hasRegion) {
            return true;
        }

        try {
            return ! Storage::disk($diskName)->getAdapter() instanceof AwsS3V3Adapter;
        } catch (Throwable) {
            return false;
        }
    }
}
