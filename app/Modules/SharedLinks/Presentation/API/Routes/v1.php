<?php

use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\SharedLinks\Presentation\API\Controllers\SharedLinkController;
use Illuminate\Support\Facades\Route;

// Control-panel routes (Authenticated + Permission + Department Scoped)
Route::prefix('shares')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed', 'permission:'.SystemPermission::SHARED_LINKS_MANAGE->value])
    ->group(function (): void {
        Route::get('/', [SharedLinkController::class, 'index'])
            ->name('shares.index');

        Route::post('/', [SharedLinkController::class, 'store'])
            ->name('shares.store');

        Route::match(['put', 'patch'], '{share}', [SharedLinkController::class, 'update'])
            ->whereUuid('share')
            ->name('shares.update');

        Route::delete('{share}', [SharedLinkController::class, 'destroy'])
            ->whereUuid('share')
            ->name('shares.destroy');
    });
