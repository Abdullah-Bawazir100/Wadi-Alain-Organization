<?php

namespace App\Modules\Archive\Infrastructure\Providers;

use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\Archive\Infrastructure\Repositories\FileRepositoryImplementation;
use App\Modules\Archive\Infrastructure\Repositories\FolderRepositoryImplementation;
use App\Modules\Archive\Infrastructure\Services\ArchiveDepartmentFolderProvisioner;
use App\Modules\Archive\Infrastructure\Storage\S3ArchiveCloudStorage;
use App\Modules\Archive\Presentation\Console\GenerateArchiveThumbnailsCommand;
use App\Shared\Archive\Contracts\DepartmentArchiveProvisionerInterface;
use Illuminate\Support\ServiceProvider;

class ArchiveServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            FolderRepositoryInterface::class,
            FolderRepositoryImplementation::class
        );

        $this->app->bind(
            FileRepositoryInterface::class,
            FileRepositoryImplementation::class
        );

        $this->app->bind(
            ArchiveCloudStorageInterface::class,
            S3ArchiveCloudStorage::class
        );

        $this->app->bind(
            DepartmentArchiveProvisionerInterface::class,
            ArchiveDepartmentFolderProvisioner::class
        );
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                GenerateArchiveThumbnailsCommand::class,
            ]);
        }
    }
}
