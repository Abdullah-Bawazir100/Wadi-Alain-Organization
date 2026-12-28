<?php

use App\Modules\ActivityLogs\Infrastructure\Providers\ActivityLogServiceProvider;
use App\Modules\AI\Infrastructure\Providers\AiModuleServiceProvider;
use App\Modules\Archive\Infrastructure\Providers\ArchiveServiceProvider;
use App\Modules\Auth\Infrastructure\Providers\AuthServiceProvider;
use App\Modules\Backups\Infrastructure\Providers\BackupServiceProvider;
use App\Modules\Departments\Infrastructure\Providers\DepartmentServiceProvider;
use App\Modules\Home\Infrastructure\Providers\HomeServiceProvider;
use App\Modules\Identity\Infrastructure\Providers\IdentityServiceProvider;
use App\Modules\RecycleBin\Infrastructure\Providers\RecycleBinServiceProvider;
use App\Modules\Settings\Infrastructure\Providers\SettingServiceProvider;
use App\Modules\SharedLinks\Infrastructure\Providers\SharedLinkServiceProvider;
use App\Modules\Users\Infrastructure\Providers\UserServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    ActivityLogServiceProvider::class,
    AiModuleServiceProvider::class,
    ArchiveServiceProvider::class,
    AuthServiceProvider::class,
    BackupServiceProvider::class,
    DepartmentServiceProvider::class,
    HomeServiceProvider::class,
    IdentityServiceProvider::class,
    RecycleBinServiceProvider::class,
    SettingServiceProvider::class,
    SharedLinkServiceProvider::class,
    UserServiceProvider::class,
];
