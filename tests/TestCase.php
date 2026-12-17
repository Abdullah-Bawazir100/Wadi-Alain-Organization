<?php

namespace Tests;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\SystemPermission;
use App\Modules\Identity\Domain\Enums\SystemRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    protected function tearDown(): void
    {
        Paginator::currentPathResolver(static fn (): string => '/');

        parent::tearDown();
    }

    protected function actingAsSuperAdmin(?User $user = null): User
    {
        if (! Role::query()->where('name', SystemRole::SUPER_ADMIN->value)->where('guard_name', SystemPermission::GUARD)->exists()) {
            $this->seed(RolesAndPermissionsSeeder::class);
        }

        $user ??= User::withoutEvents(
            fn () => User::factory()->create(['must_change_password' => false])
        );

        if (! $user->hasRole(SystemRole::SUPER_ADMIN->value)) {
            $user->assignRole(SystemRole::SUPER_ADMIN->value);
        }

        Sanctum::actingAs($user, ['*']);

        return $user;
    }
}
