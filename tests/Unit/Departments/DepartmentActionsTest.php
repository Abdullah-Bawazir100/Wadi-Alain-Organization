<?php

namespace Tests\Unit\Departments;

use App\Models\Department;
use App\Modules\Departments\Application\Actions\ActivateDepartmentAction;
use App\Modules\Departments\Application\Actions\CreateDepartmentAction;
use App\Modules\Departments\Application\Actions\DeactivateDepartmentAction;
use App\Modules\Departments\Application\Actions\FindDepartmentByIdAction;
use App\Modules\Departments\Application\Actions\GetDepartmentStatsAction;
use App\Modules\Departments\Application\Actions\GetDepartmentsUsersStatsAction;
use App\Modules\Departments\Application\Actions\UpdateDepartmentAction;
use App\Modules\Departments\Application\DTOs\CreateDepartmentDTO;
use App\Modules\Departments\Application\DTOs\DepartmentStatsDTO;
use App\Modules\Departments\Application\DTOs\UpdateDepartmentDTO;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyActiveException;
use App\Modules\Departments\Domain\Exceptions\DepartmentAlreadyDeactivatedException;
use App\Modules\Departments\Domain\Exceptions\DepartmentNotFoundException;
use App\Modules\Departments\Domain\Repositories\DepartmentRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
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

    public function test_deactivate_department_deactivates_and_records_activity(): void
    {
        $department = new Department(['name' => 'نشط', 'is_active' => true]);
        $deactivated = new Department(['name' => 'نشط', 'is_active' => false]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(5)->andReturn($department);
        $repository->shouldReceive('deactivate')->once()->with($department)->andReturn($deactivated);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'departments' && $dto->event === 'deactivated'));

        $action = new DeactivateDepartmentAction($repository, $logger);

        $this->assertSame($deactivated, $action->execute(5));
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

    public function test_activate_department_activates_and_records_activity(): void
    {
        $department = new Department(['name' => 'موقف', 'is_active' => false]);
        $activated = new Department(['name' => 'موقف', 'is_active' => true]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('findById')->once()->with(7)->andReturn($department);
        $repository->shouldReceive('activate')->once()->with($department)->andReturn($activated);

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(fn (RecordActivityDTO $dto): bool => $dto->logName === 'departments' && $dto->event === 'activated'));

        $action = new ActivateDepartmentAction($repository, $logger);

        $this->assertSame($activated, $action->execute(7));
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
        $collection = collect([
            new Department(['name' => 'قسم التقنية', 'is_active' => true]),
        ]);

        $repository = Mockery::mock(DepartmentRepositoryInterface::class);
        $repository->shouldReceive('getUsersStats')->once()->andReturn($collection);

        $action = new GetDepartmentsUsersStatsAction($repository);

        $this->assertSame($collection, $action->execute());
    }
}
