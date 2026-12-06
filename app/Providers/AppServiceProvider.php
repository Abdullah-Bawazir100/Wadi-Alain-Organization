<?php

namespace App\Providers;

use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use App\Shared\Cache\Services\SpatieResponseCacheInvalidator;
use App\Shared\Storage\Contracts\FileStorageInterface;
use App\Shared\Storage\Services\LaravelFileStorage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('api', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('API_RATE_LIMIT_PER_MINUTE', 120));

            return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('auth-password', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('AUTH_PASSWORD_RATE_LIMIT_PER_MINUTE', 10));

            return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('uploads', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) env('UPLOAD_RATE_LIMIT_PER_MINUTE', 30));

            return Limit::perMinute($maxAttempts)->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }
}
