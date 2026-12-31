<?php

use App\Modules\Backups\Presentation\API\Controllers\BackupController;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Illuminate\Support\Facades\Route;

Route::prefix('backups')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed', 'role:'.SystemRole::SUPER_ADMIN->value])
    ->group(function (): void {

        Route::get('/', [BackupController::class, 'index'])
            ->name('backups.index')
            ->middleware('permission:'.SystemPermission::BACKUPS_CREATE->value);

        Route::get('download', [BackupController::class, 'download'])
            ->name('backups.download')
            ->middleware(['permission:'.SystemPermission::BACKUPS_CREATE->value, 'throttle:20,60,backup-download:']);

        Route::post('/', [BackupController::class, 'store'])
            ->name('backups.store')
            ->middleware(['permission:'.SystemPermission::BACKUPS_CREATE->value, 'throttle:5,60,backup-create:']);

        Route::post('restore', [BackupController::class, 'restore'])
            ->name('backups.restore')
            ->middleware(['permission:'.SystemPermission::BACKUPS_RESTORE->value, 'throttle:2,60,backup-restore:']);

    });
