<?php

namespace App\Providers;

use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use App\Shared\Cache\Services\SpatieResponseCacheInvalidator;
use App\Shared\Storage\Contracts\FileStorageInterface;
use App\Shared\Storage\Services\LaravelFileStorage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            ResponseCacheInvalidatorInterface::class,
            SpatieResponseCacheInvalidator::class
        );

        $this->app->bind(
            FileStorageInterface::class,
            LaravelFileStorage::class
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
