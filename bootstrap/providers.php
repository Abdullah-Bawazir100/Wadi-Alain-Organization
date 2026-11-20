<?php

use App\Modules\ActivityLogs\Infrastructure\Providers\ActivityLogServiceProvider;
use App\Modules\Departments\Infrastructure\Providers\DepartmentServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    ActivityLogServiceProvider::class,
    DepartmentServiceProvider::class,
];
