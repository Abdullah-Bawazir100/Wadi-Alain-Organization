<?php

namespace App\Modules\ActivityLogs\Infrastructure\Providers;

use App\Modules\ActivityLogs\Domain\Repositories\ActivityLogRepositoryInterface;
use App\Modules\ActivityLogs\Infrastructure\Repositories\ActivityLogRepositoryImplementation;
use App\Modules\ActivityLogs\Infrastructure\Services\SpatieActivityLogger;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;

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

    public function boot(): void
    {
        Activity::created(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });
    }
}
