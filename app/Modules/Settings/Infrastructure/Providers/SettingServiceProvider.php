<?php

namespace App\Modules\Settings\Infrastructure\Providers;

use App\Modules\Settings\Domain\Repositories\SettingRepositoryInterface;
use App\Modules\Settings\Infrastructure\Repositories\SettingRepositoryImplementation;
use App\Modules\Settings\Infrastructure\Services\DatabaseSecuritySettingsProvider;
use App\Shared\Settings\Contracts\SecuritySettingsProviderInterface;
use Illuminate\Support\ServiceProvider;

class SettingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            SettingRepositoryInterface::class,
            SettingRepositoryImplementation::class
        );

        $this->app->bind(
            SecuritySettingsProviderInterface::class,
            DatabaseSecuritySettingsProvider::class
        );
    }
}
