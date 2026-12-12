<?php

namespace App\Modules\Settings\Infrastructure\Providers;

use App\Modules\Settings\Domain\Repositories\SettingRepositoryInterface;
use App\Modules\Settings\Infrastructure\Repositories\SettingRepositoryImplementation;
use App\Modules\Settings\Infrastructure\Services\DatabaseSecuritySettingsProvider;
use App\Modules\Settings\Infrastructure\Services\DatabaseSharingSettingsProvider;
use App\Shared\Settings\Contracts\SecuritySettingsProviderInterface;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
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

        $this->app->bind(
            SharingSettingsProviderInterface::class,
            DatabaseSharingSettingsProvider::class
        );
    }
}
