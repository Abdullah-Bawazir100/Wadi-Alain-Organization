<?php

namespace App\Modules\Identity\Infrastructure\Providers;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemRole;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Identity\Infrastructure\Repositories\RoleRepositoryImplementation;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            RoleRepositoryInterface::class,
            RoleRepositoryImplementation::class
        );
    }

    public function boot(): void
    {
        Gate::before(static function (mixed $user): ?bool {
            if ($user instanceof User && $user->hasRole(SystemRole::SUPER_ADMIN->value)) {
                return true;
            }

            return null;
        });

        Role::saved(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        Role::deleted(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        Permission::saved(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });

        Permission::deleted(static function (): void {
            app(ResponseCacheInvalidatorInterface::class)->clear();
        });
    }
}
