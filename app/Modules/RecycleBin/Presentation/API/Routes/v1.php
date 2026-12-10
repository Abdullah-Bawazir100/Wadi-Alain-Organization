<?php

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\RecycleBin\Presentation\API\Controllers\RecycleBinController;
use App\Modules\RecycleBin\Presentation\API\Controllers\RecycleBinStatsController;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::prefix('recycle-bin')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed'])
    ->group(function (): void {

        Route::get('stats', RecycleBinStatsController::class)
            ->name('recycle-bin.stats')
            ->middleware(['permission:'.SystemPermission::RECYCLE_BIN_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::get('/', [RecycleBinController::class, 'index'])
            ->name('recycle-bin.index')
            ->middleware(['permission:'.SystemPermission::RECYCLE_BIN_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::get('folders/{folder}', [RecycleBinController::class, 'showFolder'])
            ->whereNumber('folder')
            ->name('recycle-bin.folders.show')
            ->middleware(['permission:'.SystemPermission::RECYCLE_BIN_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::post('folders/restore', [RecycleBinController::class, 'restoreFolders'])
            ->name('recycle-bin.folders.restore')
            ->middleware('permission:'.SystemPermission::RECYCLE_BIN_RESTORE->value);

        Route::post('files/restore', [RecycleBinController::class, 'restoreFiles'])
            ->name('recycle-bin.files.restore')
            ->middleware('permission:'.SystemPermission::RECYCLE_BIN_RESTORE->value);

        Route::delete('folders', [RecycleBinController::class, 'forceDeleteFolders'])
            ->name('recycle-bin.folders.force-delete')
            ->middleware('permission:'.SystemPermission::RECYCLE_BIN_FORCE_DELETE->value);

        Route::delete('files', [RecycleBinController::class, 'forceDeleteFiles'])
            ->name('recycle-bin.files.force-delete')
            ->middleware('permission:'.SystemPermission::RECYCLE_BIN_FORCE_DELETE->value);

        Route::delete('empty', [RecycleBinController::class, 'empty'])
            ->name('recycle-bin.empty')
            ->middleware('permission:'.SystemPermission::RECYCLE_BIN_FORCE_DELETE->value);
    });
