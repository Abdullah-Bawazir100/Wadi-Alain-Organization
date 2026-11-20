<?php

namespace App\Modules\ActivityLogs\Infrastructure\Providers;

use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use App\Modules\ActivityLogs\Infrastructure\Repositories\ActivityLogRepositoryImplementation;
use App\Modules\ActivityLogs\Infrastructure\Services\SpatieActivityLogger;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use Illuminate\Support\ServiceProvider;

class ActivityLogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            ActivityLogRepositoryInterface::class,
            ActivityLogRepositoryImplementation::class
        );

        $this->app->bind(
            ActivityLoggerInterface::class,
            SpatieActivityLogger::class
        );
    }
}
