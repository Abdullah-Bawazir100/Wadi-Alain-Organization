<?php

namespace Database\Seeders;

use App\Models\Folder;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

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

        if (app()->bound(ResponseCacheInvalidatorInterface::class)) {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        }

        $this->command?->info("Archive root folder seeded: {$rootFolder->name} (ID: {$rootFolder->id})");
    }
}
