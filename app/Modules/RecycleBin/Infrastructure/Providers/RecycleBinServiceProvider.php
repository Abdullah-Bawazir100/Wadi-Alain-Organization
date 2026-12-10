<?php

namespace App\Modules\RecycleBin\Infrastructure\Providers;

use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Infrastructure\Repositories\RecycleBinRepositoryImplementation;
use Illuminate\Support\ServiceProvider;

class RecycleBinServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            RecycleBinRepositoryInterface::class,
            RecycleBinRepositoryImplementation::class
        );
    }

    public function boot(): void {}
}
