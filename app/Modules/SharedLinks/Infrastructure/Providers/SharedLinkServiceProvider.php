<?php

namespace App\Modules\SharedLinks\Infrastructure\Providers;

use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Contracts\ShareUnlockTokenServiceInterface;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Modules\SharedLinks\Infrastructure\Repositories\SharedLinkRepositoryImplementation;
use App\Modules\SharedLinks\Infrastructure\Security\CryptoShareTokenGenerator;
use App\Modules\SharedLinks\Infrastructure\Security\HmacShareUnlockTokenService;
use App\Modules\SharedLinks\Infrastructure\Services\SharedLinkInvalidatorService;
use App\Shared\Archive\Contracts\SharedLinkInvalidatorInterface;
use Illuminate\Support\ServiceProvider;

class SharedLinkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            SharedLinkRepositoryInterface::class,
            SharedLinkRepositoryImplementation::class
        );

        $this->app->bind(
            ShareTokenGeneratorInterface::class,
            CryptoShareTokenGenerator::class
        );

        $this->app->bind(
            ShareUnlockTokenServiceInterface::class,
            HmacShareUnlockTokenService::class
        );

        $this->app->bind(
            SharedLinkInvalidatorInterface::class,
            SharedLinkInvalidatorService::class
        );
    }

    public function boot(): void {}
}
