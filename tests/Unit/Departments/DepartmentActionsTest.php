<?php

namespace Tests\Unit\Departments;

use App\Models\Department;
use App\Models\Folder;
use App\Models\User;
use App\Modules\Departments\Application\Actions\ActivateDepartmentAction;
use App\Modules\Departments\Application\Actions\CreateDepartmentAction;
use App\Modules\Departments\Application\Actions\DeactivateDepartmentAction;
use App\Modules\Departments\Application\Actions\FindDepartmentByIdAction;
use App\Modules\Departments\Application\Actions\GetDepartmentStatsAction;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Departments\Application\Actions\GetDepartmentsWithUsersAction;
use App\Modules\Departments\Application\Actions\UpdateDepartmentAction;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use App\Modules\Departments\Domain\Exceptions\CannotDeactivateOwnDepartmentException;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyActiveException;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyDeactivatedException;
use App\Modules\Departments\Domain\Exceptions\DepartmentHasActiveUsersException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Archive\Contracts\DepartmentArchiveProvisionerInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class DepartmentActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_create_department_action_delegates_to_repository(): void
    {
        $dto = CreateDepartmentDTO::fromArray(['name' => 'قسم المالية', 'description' => 'الحسابات']);
        $department = new Department(['name' => 'قسم المالية', 'description' => 'الحسابات']);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with($dto->toArray())
            ->andReturn($department);

        $action = new CreateDepartmentAction($repository);

        $this->assertSame($department, $action->execute($dto));
    }

    public function test_create_department_action_provisions_archive_folder_when_provisioner_is_injected(): void
    {
        $actor = new User;
        $actor->forceFill(['id' => 1, 'name' => 'مدير']);

        $dto = CreateDepartmentDTO::fromArray(['name' => 'قسم الإعلام', 'description' => 'الإعلام']);
        $department = new Department(['name' => 'قسم الإعلام', 'description' => 'الإعلام']);
        $department->forceFill(['id' => 7]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with($dto->toArray())
            ->andReturn($department);

        $provisioner = Mockery::mock(DepartmentArchiveProvisionerInterface::class);
        $provisioner->shouldReceive('provisionForDepartment')
            ->once()
            ->with($department, $actor)
            ->andReturn(new Folder(['name' => 'قسم الإعلام', 'department_id' => 7]));

        $action = new CreateDepartmentAction($repository, $provisioner);

        $this->assertSame($department, $action->execute($dto, $actor));
    }

    public function test_find_department_by_id_throws_when_missing(): void
    {
        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(99)->andReturn(null);

        $action = new FindDepartmentByIdAction($repository);

        $this->expectException(DepartmentNotFoundException::class);
        $this->expectExceptionCode(404);

        $action->execute(99);
    }

    public function test_update_department_action_updates_existing_department(): void
    {
        $department = new Department(['name' => 'قديم']);
        $updated = new Department(['name' => 'جديد']);
        $dto = UpdateDepartmentDTO::fromArray(['name' => 'جديد']);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(1)->andReturn($department);
        $repository->shouldReceive('update')->once()->with($department, ['name' => 'جديد'])->andReturn($updated);

        $action = new UpdateDepartmentAction($repository);

        $this->assertSame($updated, $action->execute(1, $dto));
    }

    public function test_update_department_action_syncs_archive_folder_name_only_when_name_changes(): void
    {
        $actor = new User;
        $actor->forceFill(['id' => 1, 'name' => 'مدير']);

        $department = new Department(['name' => 'قسم العلاقات']);
        $department->forceFill(['id' => 3]);

        $renamedDepartment = new Department(['name' => 'قسم الاتصال المؤسسي']);
        $renamedDepartment->forceFill(['id' => 3]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $provisioner = Mockery::mock(DepartmentArchiveProvisionerInterface::class);

        // 1. Name changed -> syncDepartmentName is called
        $repository->shouldReceive('findById')->once()->with(3)->andReturn($department);
        $repository->shouldReceive('update')
            ->once()
            ->with($department, ['name' => 'قسم الاتصال المؤسسي'])
            ->andReturn($renamedDepartment);

        $provisioner->shouldReceive('syncDepartmentName')
            ->once()
            ->with($renamedDepartment, 'قسم العلاقات', $actor)
            ->andReturn(new Folder(['name' => 'قسم الاتصال المؤسسي', 'department_id' => 3]));

        $action = new UpdateDepartmentAction(
            departmentRepository: $repository,
            archiveProvisioner: $provisioner,
        );

        $this->assertSame(
            $renamedDepartment,
            $action->execute(3, UpdateDepartmentDTO::fromArray(['name' => 'قسم الاتصال المؤسسي']), $actor)
        );

        // 2. Only description changed (same name) -> syncDepartmentName is NOT called
        $sameNameDept = new Department(['name' => 'قسم الاتصال المؤسسي', 'description' => 'وصف جديد']);
        $sameNameDept->forceFill(['id' => 3]);

        $repository->shouldReceive('findById')->once()->with(3)->andReturn($renamedDepartment);
        $repository->shouldReceive('update')
            ->once()
            ->with($renamedDepartment, ['description' => 'وصف جديد'])
            ->andReturn($sameNameDept);

        $this->assertSame(
            $sameNameDept,
            $action->execute(3, UpdateDepartmentDTO::fromArray(['description' => 'وصف جديد']), $actor)
        );
    }

    public function test_deactivate_department_throws_409_when_already_inactive(): void
    {
        $department = new Department(['name' => 'موقف', 'is_active' => false]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(5)->andReturn($department);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new DeactivateDepartmentAction($repository, $logger);

        $this->expectException(DepartmentAlreadyDeactivatedException::class);
        $this->expectExceptionCode(409);

        $action->execute(5);
    }

    public function test_deactivate_department_deactivates_empty_department_and_records_activity(): void
    {
        $department = new Department(['name' => 'نشط', 'is_active' => true]);
        $deactivated = new Department(['name' => 'نشط', 'is_active' => false]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(5)->andReturn($department);
        $repository->shouldReceive('countActiveUsers')->once()->with($department)->andReturn(0);
        $repository->shouldReceive('deactivate')->once()->with($department)->andReturn($deactivated);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'departments' && $dto->event === 'deactivated'));

        $action = new DeactivateDepartmentAction($repository, $logger);
        $result = $action->execute(5);

        $this->assertSame($deactivated, $result->department);
        $this->assertSame(0, $result->deactivatedUsersCount);
    }

    public function test_deactivate_department_with_active_users_requires_confirmation(): void
    {
        $department = new Department(['name' => 'قسم به موظفون', 'is_active' => true]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(6)->andReturn($department);
        $repository->shouldReceive('countActiveUsers')->once()->with($department)->andReturn(3);
        $repository->shouldReceive('hasUser')->once()->with($department, 1)->andReturn(false);
        $repository->shouldNotReceive('deactivateWithUsers');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new DeactivateDepartmentAction($repository, $logger);

        $this->expectException(DepartmentHasActiveUsersException::class);
        $this->expectExceptionCode(409);

        $action->execute(6, confirm: false, actorId: 1);
    }

    public function test_deactivate_department_prevents_deactivating_own_department(): void
    {
        $department = new Department(['name' => 'قسمي', 'is_active' => true]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(6)->andReturn($department);
        $repository->shouldReceive('hasUser')->once()->with($department, 1)->andReturn(true);
        $repository->shouldNotReceive('countActiveUsers');
        $repository->shouldNotReceive('deactivateWithUsers');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new DeactivateDepartmentAction($repository, $logger);

        $this->expectException(CannotDeactivateOwnDepartmentException::class);
        $this->expectExceptionCode(409);

        $action->execute(6, confirm: true, actorId: 1);
    }

    public function test_deactivate_department_with_confirmation_deactivates_department_and_users(): void
    {
        $department = new Department(['name' => 'قسم التقنية', 'is_active' => true]);
        $deactivated = new Department(['name' => 'قسم التقنية', 'is_active' => false]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(6)->andReturn($department);
        $repository->shouldReceive('countActiveUsers')->once()->with($department)->andReturn(2);
        $repository->shouldReceive('hasUser')->once()->with($department, 1)->andReturn(false);
        $repository->shouldReceive('deactivateWithUsers')->once()->with($department)->andReturn([
            'department' => $deactivated,
            'deactivated_users_count' => 2,
        ]);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'departments'
                && $dto->event === 'deactivated'
                && ($dto->properties['deactivated_users_count'] ?? null) === 2));

        $action = new DeactivateDepartmentAction($repository, $logger);
        $result = $action->execute(6, confirm: true, actorId: 1);

        $this->assertSame($deactivated, $result->department);
        $this->assertSame(2, $result->deactivatedUsersCount);
    }

    public function test_activate_department_throws_409_when_already_active(): void
    {
        $department = new Department(['name' => 'نشط', 'is_active' => true]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(7)->andReturn($department);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $action = new ActivateDepartmentAction($repository, $logger);

        $this->expectException(DepartmentAlreadyActiveException::class);
        $this->expectExceptionCode(409);

        $action->execute(7);
    }

    public function test_activate_department_activates_department_only_by_default_and_records_activity(): void
    {
        $department = new Department(['name' => 'موقف', 'is_active' => false]);
        $activated = new Department(['name' => 'موقف', 'is_active' => true]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(7)->andReturn($department);
        $repository->shouldNotReceive('countInactiveUsers');
        $repository->shouldNotReceive('activateWithUsers');
        $repository->shouldReceive('activate')->once()->with($department)->andReturn($activated);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'departments' && $dto->event === 'activated'));

        $action = new ActivateDepartmentAction($repository, $logger);
        $result = $action->execute(7);

        $this->assertSame($activated, $result->department);
        $this->assertSame(0, $result->activatedUsersCount);
    }

    public function test_activate_department_with_users_activates_department_and_inactive_users(): void
    {
        $department = new Department(['name' => 'قسم التقنية', 'is_active' => false]);
        $activated = new Department(['name' => 'قسم التقنية', 'is_active' => true]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(7)->andReturn($department);
        $repository->shouldReceive('countInactiveUsers')->once()->with($department)->andReturn(2);
        $repository->shouldReceive('activateWithUsers')->once()->with($department)->andReturn([
            'department' => $activated,
            'activated_users_count' => 2,
        ]);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'departments'
                && $dto->event === 'activated'
                && ($dto->properties['activated_users_count'] ?? null) === 2));

        $action = new ActivateDepartmentAction($repository, $logger);
        $result = $action->execute(7, activateUsers: true);

        $this->assertSame($activated, $result->department);
        $this->assertSame(2, $result->activatedUsersCount);
    }

    public function test_get_department_stats_action_returns_stats_dto(): void
    {
        $stats = new DepartmentStatsDTO(total: 4, active: 3, inactive: 1);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('getStats')->once()->andReturn($stats);

        $action = new GetDepartmentStatsAction($repository);

        $this->assertSame($stats, $action->execute());
    }

    public function test_get_departments_users_stats_action_delegates_to_repository(): void
    {
        $paginator = new LengthAwarePaginator(
            [new Department(['name' => 'قسم التقنية', 'is_active' => true])],
            1,
            15,
            1
        );

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('getUsersStats')->once()->with(100)->andReturn($paginator);

        $action = new GetDepartmentsUsersStatsAction($repository);

        $this->assertSame($paginator, $action->execute(250));
    }

    public function test_get_departments_with_users_action_delegates_to_repository(): void
    {
        $paginator = new LengthAwarePaginator(
            [new Department(['name' => 'قسم التقنية', 'is_active' => true])],
            1,
            15,
            1
        );

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('getAllWithUsers')->once()->with(1)->andReturn($paginator);

        $action = new GetDepartmentsWithUsersAction($repository);

        $this->assertSame($paginator, $action->execute(0));
    }
}
