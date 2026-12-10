<?php

use App\Modules\Archive\Presentation\API\Controllers\FileController;
use App\Modules\Archive\Presentation\API\Controllers\FolderController;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use Illuminate\Support\Facades\Route;
use Spatie\ResponseCache\Middlewares\CacheResponse;

Route::prefix('archive')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed'])
    ->group(function (): void {
        // Folders
        Route::get('folders', [FolderController::class, 'index'])
            ->name('archive.folders.index')
            ->middleware(['permission:'.SystemPermission::ARCHIVE_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::get('folders/{folder}', [FolderController::class, 'show'])
            ->whereNumber('folder')
            ->name('archive.folders.show')
            ->middleware(['permission:'.SystemPermission::ARCHIVE_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::post('folders', [FolderController::class, 'store'])
            ->name('archive.folders.store')
            ->middleware('permission:'.SystemPermission::ARCHIVE_CREATE_FOLDERS->value);

        Route::match(['put', 'patch'], 'folders/{folder}', [FolderController::class, 'update'])
            ->whereNumber('folder')
            ->name('archive.folders.update')
            ->middleware('permission:'.SystemPermission::ARCHIVE_UPDATE_FOLDERS->value);

        Route::match(['put', 'patch'], 'folders/{folder}/move', [FolderController::class, 'move'])
            ->whereNumber('folder')
            ->name('archive.folders.move')
            ->middleware('permission:'.SystemPermission::ARCHIVE_UPDATE_FOLDERS->value);

        Route::delete('folders', [FolderController::class, 'destroy'])
            ->name('archive.folders.destroy')
            ->middleware('permission:'.SystemPermission::ARCHIVE_DELETE_FOLDERS->value);

        // Files
        Route::get('files', [FileController::class, 'index'])
            ->name('archive.files.index')
            ->middleware(['permission:'.SystemPermission::ARCHIVE_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::get('files/{file}', [FileController::class, 'show'])
            ->whereNumber('file')
            ->name('archive.files.show')
            ->middleware(['permission:'.SystemPermission::ARCHIVE_VIEW->value, CacheResponse::for(lifetime: 300)]);

        Route::post('files/presign', [FileController::class, 'presign'])
            ->name('archive.files.presign')
            ->middleware(['permission:'.SystemPermission::ARCHIVE_UPLOAD_FILES->value, 'throttle:uploads']);

        Route::post('files/confirm', [FileController::class, 'confirm'])
            ->name('archive.files.confirm')
            ->middleware(['permission:'.SystemPermission::ARCHIVE_UPLOAD_FILES->value, 'throttle:uploads']);

        Route::match(['put', 'patch'], 'files/move', [FileController::class, 'move'])
            ->name('archive.files.move')
            ->middleware('permission:'.SystemPermission::ARCHIVE_UPDATE_FILES->value);

        Route::match(['put', 'patch'], 'files/{file}', [FileController::class, 'update'])
            ->whereNumber('file')
            ->name('archive.files.update')
            ->middleware('permission:'.SystemPermission::ARCHIVE_UPDATE_FILES->value);

        Route::delete('files', [FileController::class, 'destroy'])
            ->name('archive.files.destroy')
            ->middleware('permission:'.SystemPermission::ARCHIVE_DELETE_FILES->value);
    });
