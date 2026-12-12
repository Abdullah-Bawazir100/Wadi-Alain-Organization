<?php

namespace App\Modules\Users\Infrastructure\Providers;

use App\Models\User;
use App\Models\UserAttachment;
use App\Modules\Users\Domain\Contracts\UserCredentialsDispatcherInterface;
use App\Modules\Users\Domain\Repositories\UserAttachmentRepositoryInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Modules\Users\Infrastructure\Notifications\QueuedUserCredentialsDispatcher;
use App\Modules\Users\Infrastructure\Repositories\UserAttachmentRepositoryImplementation;
use App\Modules\Users\Infrastructure\Repositories\UserRepositoryImplementation;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\ServiceProvider;

class UserServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            UserRepositoryInterface::class,
            UserRepositoryImplementation::class
        );

        $this->app->bind(
            UserAttachmentRepositoryInterface::class,
            UserAttachmentRepositoryImplementation::class
        );

        $this->app->bind(
            UserCredentialsDispatcherInterface::class,
            QueuedUserCredentialsDispatcher::class
        );
    }

    public function boot(): void
    {
        User::saved(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        User::deleted(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        UserAttachment::saved(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        UserAttachment::deleted(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });
    }
}
