<?php

use App\Modules\SharedLinks\Presentation\Web\PublicShareWebController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

if ((bool) config('sharing.web_preview_enabled', true)) {
    $prefix = trim((string) config('sharing.public_path_prefix', 'share'), '/') ?: 'share';

    Route::prefix($prefix)
        ->group(function (): void {
            Route::get('{token}', [PublicShareWebController::class, 'show'])
                ->name('public.share.web.show')
                ->middleware('throttle:public-shares');

            Route::get('{token}/live', [PublicShareWebController::class, 'live'])
                ->name('public.share.web.live')
                ->middleware('throttle:public-share-live');

            Route::post('{token}/verify-password', [PublicShareWebController::class, 'verifyPassword'])
                ->name('public.share.web.verify-password')
                ->middleware('throttle:public-share-password');

            Route::get('{token}/folders/{folder}', [PublicShareWebController::class, 'browseFolder'])
                ->whereNumber('folder')
                ->name('public.share.web.folder')
                ->middleware('throttle:public-shares');

            Route::get('{token}/files/{file}/view', [PublicShareWebController::class, 'viewFile'])
                ->whereNumber('file')
                ->name('public.share.web.view')
                ->middleware('throttle:public-shares');

            Route::get('{token}/files/{file}/download', [PublicShareWebController::class, 'downloadFile'])
                ->whereNumber('file')
                ->name('public.share.web.download')
                ->middleware('throttle:public-shares');
        });
}
