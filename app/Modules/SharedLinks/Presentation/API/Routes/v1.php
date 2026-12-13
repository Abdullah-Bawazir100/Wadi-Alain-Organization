<?php

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\SharedLinks\Presentation\API\Controllers\SharedLinkController;
use Illuminate\Support\Facades\Route;

// Control-panel routes (Authenticated + Separated Permissions + Smart Department/Owner Scoping)
Route::prefix('shares')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed'])
    ->group(function (): void {
        $listPermissions = implode('|', [
            SystemPermission::SHARED_LINKS_VIEW->value,
            SystemPermission::SHARED_LINKS_UPDATE->value,
            SystemPermission::SHARED_LINKS_REVOKE->value,
        ]);

        Route::get('/', [SharedLinkController::class, 'index'])
            ->name('shares.index')
            ->middleware('permission:'.$listPermissions);

        Route::post('/', [SharedLinkController::class, 'store'])
            ->name('shares.store')
            ->middleware('permission:'.SystemPermission::SHARED_LINKS_CREATE->value);

        Route::match(['put', 'patch'], '{share}', [SharedLinkController::class, 'update'])
            ->whereUuid('share')
            ->name('shares.update')
            ->middleware('permission:'.SystemPermission::SHARED_LINKS_UPDATE->value);

        Route::delete('{share}', [SharedLinkController::class, 'destroy'])
            ->whereUuid('share')
            ->name('shares.destroy')
            ->middleware('permission:'.SystemPermission::SHARED_LINKS_REVOKE->value);
    });
