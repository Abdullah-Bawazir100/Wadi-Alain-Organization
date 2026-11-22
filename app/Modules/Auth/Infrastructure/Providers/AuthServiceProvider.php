<?php

namespace App\Modules\Auth\Infrastructure\Providers;

use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Modules\Auth\Domain\Services\LoginRateLimiterInterface;
use App\Modules\Auth\Infrastructure\Repositories\AuthRepositoryImplementation;
use App\Modules\Auth\Infrastructure\Services\CacheLoginRateLimiter;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            AuthRepositoryInterface::class,
            AuthRepositoryImplementation::class
        );

        $this->app->bind(
            LoginRateLimiterInterface::class,
            CacheLoginRateLimiter::class
        );
    }
}
