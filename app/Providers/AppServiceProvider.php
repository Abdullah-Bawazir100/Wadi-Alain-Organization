<?php

namespace App\Providers;

use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use App\Shared\Cache\Services\SpatieResponseCacheInvalidator;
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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
