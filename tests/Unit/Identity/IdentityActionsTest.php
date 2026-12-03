<?php

namespace Tests\Unit\Identity;

use App\Models\User;
use App\Modules\Identity\Application\Actions\AssignCustomUserPermissionsAction;
use App\Modules\Identity\Application\Actions\CreateRoleAction;
use App\Modules\Identity\Application\Actions\DeleteRoleAction;
use App\Modules\Identity\Application\Actions\GetGroupedPermissionsAction;
use App\Modules\Identity\Application\Actions\SyncUserRolesAction;
use App\Modules\Identity\Application\Actions\UpdateRoleAction;
use App\Modules\Identity\Application\DTOs\CreateRoleDTO;
use App\Modules\Identity\Application\DTOs\UpdateRoleDTO;
use App\Modules\Identity\Domain\Exceptions\CannotModifyOwnRolesException;
use App\Modules\Identity\Domain\Exceptions\ProtectedRoleException;
use App\Modules\Identity\Domain\Exceptions\RoleHasAssignedUsersException;
use App\Modules\Identity\Domain\Exceptions\RoleNotFoundException;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Cache\Contracts\ResponseCacheInvalidatorInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class IdentityActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_get_grouped_permissions_action_groups_by_module_in_canonical_order(): void
    {
        $deptPerm = new Permission;
        $deptPerm->setRawAttributes(['id' => 2, 'name' => 'departments.view', 'group' => 'departments', 'label' => 'عرض الأقسام']);

        $userPerm = new Permission;
        $userPerm->setRawAttributes(['id' => 1, 'name' => 'users.view', 'group' => 'users', 'label' => 'عرض المستخدمين']);

        $repository = Mockery::mock(RoleRepositoryInterface::class);
        $repository->shouldReceive('allPermissions')->once()->andReturn(collect([$deptPerm, $userPerm]));

        $groups = (new GetGroupedPermissionsAction($repository))->execute();

        $this->assertCount(2, $groups);
        $this->assertSame('users', $groups[0]['group']);
        $this->assertSame('إدارة المستخدمين', $groups[0]['label']);
        $this->assertSame('users.view', $groups[0]['permissions'][0]['name']);

        $this->assertSame('departments', $groups[1]['group']);
        $this->assertSame('إدارة الأقسام', $groups[1]['label']);
    }

    public function test_create_role_action_creates_role_and_logs_activity(): void
    {
        $dto = CreateRoleDTO::fromArray([
            'name' => 'hr_manager',
            'label' => 'مدير الموارد البشرية',
            'permissions' => ['users.view', 'users.create'],
        ]);

        $role = new Role;
        $role->setRawAttributes(['id' => 2, 'name' => 'hr_manager', 'label' => 'مدير الموارد البشرية']);

        $repository = Mockery::mock(RoleRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with($dto->toArray(), ['users.view', 'users.create'])
            ->andReturn($role);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $log): bool => $log->logName === 'roles' && $log->event === 'created'));

        $action = new CreateRoleAction($repository, $logger);

        $this->assertSame($role, $action->execute($dto));
    }

    public function test_update_role_throws_409_for_protected_system_role(): void
    {
        $superAdmin = new Role;
        $superAdmin->setRawAttributes(['id' => 1, 'name' => 'super_admin', 'is_system' => true]);

        $repository = Mockery::mock(RoleRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(1)->andReturn($superAdmin);
        $repository->shouldNotReceive('update');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);
        $cache->shouldNotReceive('clear');

        $this->expectException(ProtectedRoleException::class);
        $this->expectExceptionCode(409);

        (new UpdateRoleAction($repository, $logger, $cache))->execute(1, UpdateRoleDTO::fromArray(['label' => 'تعديل']));
    }

    public function test_delete_role_throws_409_when_role_has_assigned_users_or_404_when_missing(): void
    {
        $role = new Role;
        $role->setRawAttributes(['id' => 3, 'name' => 'editor', 'is_system' => false]);

        $repository = Mockery::mock(RoleRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(3)->andReturn($role);
        $repository->shouldReceive('countUsers')->once()->with($role)->andReturn(2);
        $repository->shouldNotReceive('delete');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new DeleteRoleAction($repository, $logger);

        try {
            $action->execute(3);
            $this->fail('Expected RoleHasAssignedUsersException');
        } catch (RoleHasAssignedUsersException $exception) {
            $this->assertSame(409, $exception->getCode());
            $this->assertSame(2, $exception->usersCount);
            $this->assertTrue($exception->errors()['requires_confirmation']);
        }

        $confirmRepo = Mockery::mock(RoleRepositoryInterface::class);
        $confirmRepo->shouldReceive('findById')->once()->with(3)->andReturn($role);
        $confirmRepo->shouldReceive('countUsers')->once()->with($role)->andReturn(2);
        $confirmRepo->shouldReceive('deleteWithUsers')->once()->with($role)->andReturn(2);

        $confirmLogger = Mockery::mock(ActivityLoggerInterface::class);
        $confirmLogger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'roles'
                && $dto->event === 'deleted'
                && ($dto->properties['detached_users_count'] ?? null) === 2));

        $result = (new DeleteRoleAction($confirmRepo, $confirmLogger))->execute(3, confirm: true);
        $this->assertSame(3, $result->roleId);
        $this->assertSame(2, $result->detachedUsersCount);

        $missingRepo = Mockery::mock(RoleRepositoryInterface::class);
        $missingRepo->shouldReceive('findById')->once()->with(999)->andReturn(null);

        $this->expectException(RoleNotFoundException::class);
        (new DeleteRoleAction($missingRepo, $logger))->execute(999);
    }

    public function test_sync_user_roles_prevents_modifying_own_roles(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 5, 'name' => 'مدير']);

        $userRepository = Mockery::mock(UserRepositoryInterface::class);
        $userRepository->shouldReceive('findById')->once()->with(5)->andReturn($user);

        $roleRepository = Mockery::mock(RoleRepositoryInterface::class);
        $roleRepository->shouldNotReceive('syncUserRoles');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        $this->expectException(CannotModifyOwnRolesException::class);
        $this->expectExceptionCode(409);

        (new SyncUserRolesAction($userRepository, $roleRepository, $logger, $cache))
            ->execute(userId: 5, roleIds: [2], actorId: 5);
    }

    public function test_assign_custom_user_permissions_prevents_modifying_own_permissions_and_logs_activity(): void
    {
        $selfUser = new User;
        $selfUser->setRawAttributes(['id' => 5, 'name' => 'مدير']);

        $userRepository = Mockery::mock(UserRepositoryInterface::class);
        $userRepository->shouldReceive('findById')->once()->with(5)->andReturn($selfUser);

        $roleRepository = Mockery::mock(RoleRepositoryInterface::class);
        $roleRepository->shouldNotReceive('assignCustomPermissions');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $cache = Mockery::mock(ResponseCacheInvalidatorInterface::class);

        try {
            (new AssignCustomUserPermissionsAction($userRepository, $roleRepository, $logger, $cache))
                ->execute(userId: 5, roleName: 'محاسب', permissions: ['users.view'], actorId: 5);
            $this->fail('Expected CannotModifyOwnRolesException');
        } catch (CannotModifyOwnRolesException $exception) {
            $this->assertSame(409, $exception->getCode());
        }

        $target = new User;
        $target->setRawAttributes(['id' => 9, 'name' => 'أحمد']);

        $targetUserRepo = Mockery::mock(UserRepositoryInterface::class);
        $targetUserRepo->shouldReceive('findById')->once()->with(9)->andReturn($target);

        $targetRoleRepo = Mockery::mock(RoleRepositoryInterface::class);
        $targetRoleRepo->shouldReceive('assignCustomPermissions')
            ->once()
            ->with($target, 'محاسب فرع المكلا', ['users.view', 'departments.view'])
            ->andReturn($target);

        $targetLogger = Mockery::mock(ActivityLoggerInterface::class);
        $targetLogger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'users'
                && ($dto->properties['custom_role'] ?? null) === 'محاسب فرع المكلا'));

        $targetCache = Mockery::mock(ResponseCacheInvalidatorInterface::class);
        $targetCache->shouldReceive('clear')->once();

        $result = (new AssignCustomUserPermissionsAction($targetUserRepo, $targetRoleRepo, $targetLogger, $targetCache))
            ->execute(userId: 9, roleName: '  محاسب فرع المكلا  ', permissions: ['users.view', 'departments.view'], actorId: 1);

        $this->assertSame($target, $result);
    }
}
