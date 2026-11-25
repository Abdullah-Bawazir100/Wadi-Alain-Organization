<?php

namespace App\Modules\Departments\Infrastructure\Providers;

use App\Models\Department;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Modules\Departments\Infrastructure\Repositories\DepartmentRepositoryImplementation;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\ServiceProvider;

class DepartmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            DepartmentRepositoryInterface::class,
            DepartmentRepositoryImplementation::class
        );
    }

    public function boot(): void
    {
        Department::saved(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        Department::deleted(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });
    }
}
