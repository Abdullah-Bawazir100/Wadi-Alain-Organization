<?php

use App\Modules\ActivityLogs\Infrastructure\Providers\ActivityLogServiceProvider;
use App\Modules\Auth\Infrastructure\Providers\AuthServiceProvider;
use App\Modules\Departments\Infrastructure\Providers\DepartmentServiceProvider;
use App\Modules\Users\Infrastructure\Providers\UserServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    ActivityLogServiceProvider::class,
    AuthServiceProvider::class,
    DepartmentServiceProvider::class,
    UserServiceProvider::class,
];
