<?php

namespace App\Providers;

use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Modules\Departments\Infrastructure\Repositories\DepartmentRepositoryImplementation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            DepartmentRepositoryInterface::class,
            DepartmentRepositoryImplementation::class
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
