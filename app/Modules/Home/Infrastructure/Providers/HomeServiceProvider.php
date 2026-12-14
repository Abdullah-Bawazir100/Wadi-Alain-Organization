<?php

namespace App\Modules\Home\Infrastructure\Providers;

use App\Modules\Home\Domain\Repositories\HomeStatsRepositoryInterface;
use App\Modules\Home\Infrastructure\Repositories\HomeStatsRepositoryImplementation;
use Illuminate\Support\ServiceProvider;

class HomeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            HomeStatsRepositoryInterface::class,
            HomeStatsRepositoryImplementation::class
        );
    }
}
