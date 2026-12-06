<?php

namespace Tests\Unit\Users;

use App\Models\Department;
use App\Models\User;
use App\Modules\Users\Application\Actions\ActivateUserAction;
use App\Modules\Users\Application\Actions\DeactivateUserAction;
use App\Modules\Users\Application\Actions\FindUserByIdAction;
use App\Modules\Users\Application\Actions\GetUserStatsAction;
use App\Modules\Users\Application\Actions\ServeUserImageAction;
use App\Modules\Users\Application\Actions\UpdateUserAction;
use App\Modules\Users\Application\DTOs\UpdateUserDTO;
use App\Modules\Users\Application\DTOs\UserStatsDTO;
use App\Modules\Users\Domain\Exceptions\CannotChangeOwnStatusException;
use App\Modules\Users\Domain\Exceptions\CannotDeactivateSelfException;
use App\Modules\Users\Domain\Exceptions\UserAlreadyActiveException;
use App\Modules\Users\Domain\Exceptions\UserAlreadyDeactivatedException;
use App\Modules\Users\Domain\Exceptions\UserDepartmentInactiveException;
use App\Modules\Users\Domain\Exceptions\UserImageNotFoundException;
use App\Modules\Users\Domain\Exceptions\UserNotFoundException;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class UserActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_find_user_by_id_throws_404_when_missing(): void
    {
        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(999)->andReturn(null);

        $action = new FindUserByIdAction($repository);

        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(999);
    }

    public function test_update_user_throws_404_when_missing(): void
    {
        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(999)->andReturn(null);
        $repository->shouldNotReceive('update');

        $fileStorage = Mockery::mock(FileStorageInterface::class);

        $action = new UpdateUserAction($repository, $fileStorage);

        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(999, UpdateUserDTO::fromArray(['name' => 'اسم جديد']));
    }

    public function test_update_user_delegates_synced_data_to_repository(): void
    {
        $user = new User(['name' => 'قديم', 'phone' => '771111111']);
        $updated = new User(['name' => 'جديد', 'phone' => '772222222', 'user_name' => '772222222']);
        $dto = UpdateUserDTO::fromArray(['name' => 'جديد', 'phone' => '772222222']);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(5)->andReturn($user);
        $repository->shouldReceive('update')
            ->once()
            ->with($user, [
                'name' => 'جديد',
                'phone' => '772222222',
                'user_name' => '772222222',
            ], null, null)
            ->andReturn($updated);

        $fileStorage = Mockery::mock(FileStorageInterface::class);

        $action = new UpdateUserAction($repository, $fileStorage);

        $this->assertSame($updated, $action->execute(5, $dto));
    }

    public function test_deactivate_user_throws_409_when_actor_attempts_to_deactivate_self(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 10, 'name' => 'مدير', 'is_active' => true]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(10)->andReturn($user);
        $repository->shouldNotReceive('deactivate');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new DeactivateUserAction($repository, $logger);

        $this->expectException(CannotDeactivateSelfException::class);
        $this->expectExceptionCode(409);

        $action->execute(10, actorId: 10);
    }

    public function test_deactivate_user_throws_409_when_already_inactive(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 11, 'name' => 'موقف', 'is_active' => false]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(11)->andReturn($user);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new DeactivateUserAction($repository, $logger);

        $this->expectException(UserAlreadyDeactivatedException::class);
        $this->expectExceptionCode(409);

        $action->execute(11, actorId: 1);
    }

    public function test_deactivate_user_deactivates_and_records_activity(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 12, 'name' => 'أحمد', 'is_active' => true]);

        $deactivated = new User;
        $deactivated->setRawAttributes(['id' => 12, 'name' => 'أحمد', 'is_active' => false]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(12)->andReturn($user);
        $repository->shouldReceive('deactivate')->once()->with($user)->andReturn($deactivated);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'users' && $dto->event === 'deactivated'));

        $action = new DeactivateUserAction($repository, $logger);

        $this->assertSame($deactivated, $action->execute(12, actorId: 1));
    }

    public function test_activate_user_throws_409_when_actor_attempts_to_activate_self(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 13, 'name' => 'مدير', 'is_active' => true]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(13)->andReturn($user);
        $repository->shouldNotReceive('activate');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new ActivateUserAction($repository, $logger);

        $this->expectException(CannotChangeOwnStatusException::class);
        $this->expectExceptionCode(409);

        $action->execute(13, actorId: 13);
    }

    public function test_update_user_throws_409_when_actor_attempts_to_change_own_status(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 15, 'name' => 'مدير', 'is_active' => true]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(15)->andReturn($user);
        $repository->shouldNotReceive('update');

        $fileStorage = Mockery::mock(FileStorageInterface::class);

        $action = new UpdateUserAction($repository, $fileStorage);

        $this->expectException(CannotChangeOwnStatusException::class);
        $this->expectExceptionCode(409);

        $action->execute(15, UpdateUserDTO::fromArray([]), actorId: 15, attemptedStatusChange: true);
    }

    public function test_activate_user_throws_409_when_already_active(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 13, 'name' => 'نشط', 'is_active' => true]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(13)->andReturn($user);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new ActivateUserAction($repository, $logger);

        $this->expectException(UserAlreadyActiveException::class);
        $this->expectExceptionCode(409);

        $action->execute(13);
    }

    public function test_activate_user_throws_409_when_all_user_departments_are_inactive(): void
    {
        $inactiveDepartment = new Department;
        $inactiveDepartment->setRawAttributes(['id' => 9, 'name' => 'قسم المبيعات', 'is_active' => false]);

        $user = new User;
        $user->setRawAttributes(['id' => 14, 'name' => 'سالم', 'is_active' => false]);
        $user->setRelation('departments', collect([$inactiveDepartment]));

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(14)->andReturn($user);
        $repository->shouldNotReceive('activate');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new ActivateUserAction($repository, $logger);

        $this->expectException(UserDepartmentInactiveException::class);
        $this->expectExceptionCode(409);

        $action->execute(14, actorId: 1);
    }

    public function test_activate_user_activates_and_records_activity(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 14, 'name' => 'سالم', 'is_active' => false]);
        $user->setRelation('departments', collect());

        $activated = new User;
        $activated->setRawAttributes(['id' => 14, 'name' => 'سالم', 'is_active' => true]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(14)->andReturn($user);
        $repository->shouldReceive('activate')->once()->with($user)->andReturn($activated);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'users' && $dto->event === 'activated'));

        $action = new ActivateUserAction($repository, $logger);

        $this->assertSame($activated, $action->execute(14));
    }

    public function test_get_user_stats_action_returns_stats_dto(): void
    {
        $stats = new UserStatsDTO(total: 8, active: 6, inactive: 2, superAdmins: 2);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('getStats')->once()->andReturn($stats);

        $action = new GetUserStatsAction($repository);

        $this->assertSame($stats, $action->execute());
        $this->assertSame([
            'users_count' => 8,
            'active_users_count' => 6,
            'inactive_users_count' => 2,
            'super_admins_count' => 2,
        ], $stats->toArray());
    }

    public function test_serve_user_image_throws_404_when_user_has_no_image(): void
    {
        $user = new User;
        $user->setRawAttributes(['id' => 20, 'name' => 'بدون صورة', 'image' => null]);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(20)->andReturn($user);

        $fileStorage = Mockery::mock(FileStorageInterface::class);
        $fileStorage->shouldNotReceive('serve');

        $action = new ServeUserImageAction($repository, $fileStorage);

        $this->expectException(UserImageNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(20);
    }
}
